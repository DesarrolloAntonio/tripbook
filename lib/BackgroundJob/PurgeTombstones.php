<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\BackgroundJob;

use OCA\Tripbook\AppInfo\Application;
use OCA\Tripbook\ConfigLexicon;
use OCA\Tripbook\Db\AutofillRequest;
use OCA\Tripbook\Db\AutofillRequestRepository;
use OCA\Tripbook\Db\PushResultStore;
use OCA\Tripbook\Db\TripRouteStore;
use OCA\Tripbook\Service\ImmichPreviewCache;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IAppConfig;
use OCP\IDBConnection;

/**
 * Daily: physically deletes tombstones older than `tombstone_days`, stored push results older
 * than 30 days, sync clients that have not been seen for 180 days (with their results), and
 * autofill drafts older than a day.
 *
 * Per user, in ONE transaction: the old tombstones are deleted and `purged_version` is raised
 * to the highest version among them (never lowered). PullService relies on this atomicity:
 * it resets clients whose cursor is below `purged_version` and re-checks it at the end of a
 * read. Travel rows have no tombstones and are never purged. Photo files were trashed when
 * the photo was deleted; only database rows are removed here.
 *
 * @psalm-suppress UnusedClass run by the job list
 */
final class PurgeTombstones extends TimedJob {
	/** Syncable tables that keep tombstones. */
	private const array TABLES = ['tripbook_places', 'tripbook_collections', 'tripbook_memberships', 'tripbook_photos', 'tripbook_categories', 'tripbook_trips', 'tripbook_trip_photos', 'tripbook_stops', 'tripbook_trip_checklists', 'tripbook_checklist_templates', 'tripbook_trip_bookings', 'tripbook_trip_expenses'];

	/** A client unseen for this long loses its mutation record. */
	public const int STALE_CLIENT_DAYS = 180;

	/** Ids per DELETE (Oracle IN-list limit). */
	private const int BATCH = 1000;

	private const int DAY = 86400;

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly ITimeFactory $clock,
		private readonly IDBConnection $connection,
		private readonly IAppConfig $config,
		private readonly PushResultStore $pushResults,
		private readonly AutofillRequestRepository $autofillRequests,
		private readonly ImmichPreviewCache $immichPreviews,
		private readonly TripRouteStore $tripRoutes,
	) {
		parent::__construct($clock);
		$this->setInterval(24 * 3600);
		$this->setTimeSensitivity(self::TIME_INSENSITIVE);
	}

	/** @param mixed $argument */
	#[\Override]
	protected function run($argument): void {
		$now = $this->clock->getTime();
		$days = max(1, $this->config->getValueInt(Application::APP_ID, ConfigLexicon::TOMBSTONE_DAYS, ConfigLexicon::TOMBSTONE_DAYS_DEFAULT));
		$cutoff = new \DateTimeImmutable('@' . ($now - $days * self::DAY));

		foreach ($this->usersWithOldTombstones($cutoff) as $userId) {
			$this->purgeUser($userId, $cutoff);
		}

		$this->pushResults->deleteOlderThan(new \DateTimeImmutable('@' . ($now - PushResultStore::RETENTION_DAYS * self::DAY)));
		$this->removeStaleClients(new \DateTimeImmutable('@' . ($now - self::STALE_CLIENT_DAYS * self::DAY)));
		$this->autofillRequests->deleteCreatedBefore(new \DateTimeImmutable('@' . ($now - AutofillRequest::LIFETIME_SECONDS)));
		$this->immichPreviews->purgeOlderThan($now - PushResultStore::RETENTION_DAYS * self::DAY);
	}

	/** @return list<string> */
	private function usersWithOldTombstones(\DateTimeImmutable $cutoff): array {
		$users = [];
		foreach (self::TABLES as $table) {
			$qb = $this->connection->getQueryBuilder();
			$qb->selectDistinct('user_id')
				->from($table)
				->where($qb->expr()->eq('deleted', $qb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL)))
				->andWhere($qb->expr()->lt('updated_at', $qb->createNamedParameter($cutoff, IQueryBuilder::PARAM_DATETIME_IMMUTABLE)));
			$result = $qb->executeQuery();
			/** @var list<string> $userIds */
			$userIds = $result->fetchFirstColumn();
			$result->closeCursor();
			foreach ($userIds as $userId) {
				$users[$userId] = true;
			}
		}
		return array_map(strval(...), array_keys($users));
	}

	private function purgeUser(string $userId, \DateTimeImmutable $cutoff): void {
		$this->connection->beginTransaction();
		try {
			$maxVersion = 0;
			foreach (self::TABLES as $table) {
				$maxVersion = max($maxVersion, $this->purgeTable($table, $userId, $cutoff));
			}
			if ($maxVersion > 0) {
				$qb = $this->connection->getQueryBuilder();
				$qb->update('tripbook_users')
					->set('purged_version', $qb->createNamedParameter($maxVersion, IQueryBuilder::PARAM_INT))
					->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
					->andWhere($qb->expr()->lt('purged_version', $qb->createNamedParameter($maxVersion, IQueryBuilder::PARAM_INT)))
					->executeStatement();
			}
			$this->connection->commit();
		} catch (\Throwable $e) {
			$this->connection->rollBack();
			throw $e;
		}
	}

	/** @return int highest version among the deleted rows (0 when none) */
	private function purgeTable(string $table, string $userId, \DateTimeImmutable $cutoff): int {
		$maxVersion = 0;
		do {
			$qb = $this->connection->getQueryBuilder();
			$qb->select('id', 'version')
				->from($table)
				->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
				->andWhere($qb->expr()->eq('deleted', $qb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL)))
				->andWhere($qb->expr()->lt('updated_at', $qb->createNamedParameter($cutoff, IQueryBuilder::PARAM_DATETIME_IMMUTABLE)))
				->setMaxResults(self::BATCH);
			$result = $qb->executeQuery();
			/** @var list<array{id: string, version: int|numeric-string}> $rows */
			$rows = $result->fetchAll();
			$result->closeCursor();
			if ($rows === []) {
				break;
			}

			$ids = [];
			foreach ($rows as $row) {
				$ids[] = $row['id'];
				$maxVersion = max($maxVersion, (int)$row['version']);
			}

			if ($table === 'tripbook_trips') {
				$this->tripRoutes->deleteByTripIds($userId, $ids);
			}

			$qb = $this->connection->getQueryBuilder();
			$qb->delete($table)
				->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
				->andWhere($qb->expr()->eq('deleted', $qb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL)))
				->andWhere($qb->expr()->in('id', $qb->createNamedParameter($ids, IQueryBuilder::PARAM_STR_ARRAY)))
				->executeStatement();
		} while (count($rows) === self::BATCH);

		return $maxVersion;
	}

	private function removeStaleClients(\DateTimeImmutable $cutoff): void {
		$qb = $this->connection->getQueryBuilder();
		$qb->select('client_id')
			->from('tripbook_clients')
			->where($qb->expr()->lt('last_seen', $qb->createNamedParameter($cutoff, IQueryBuilder::PARAM_DATETIME_IMMUTABLE)));
		$result = $qb->executeQuery();
		$clientIds = array_map(strval(...), $result->fetchFirstColumn());
		$result->closeCursor();
		if ($clientIds === []) {
			return;
		}

		// Results first: a client row must never be gone while its results remain.
		$this->pushResults->deleteForClients($clientIds);
		foreach (array_chunk($clientIds, self::BATCH) as $chunk) {
			$qb = $this->connection->getQueryBuilder();
			$qb->delete('tripbook_clients')
				->where($qb->expr()->in('client_id', $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_STR_ARRAY)))
				->andWhere($qb->expr()->lt('last_seen', $qb->createNamedParameter($cutoff, IQueryBuilder::PARAM_DATETIME_IMMUTABLE)))
				->executeStatement();
		}
	}
}
