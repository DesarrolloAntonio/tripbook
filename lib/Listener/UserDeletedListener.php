<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Listener;

use OCA\Tripbook\Db\AutofillRequestRepository;
use OCA\Tripbook\Db\PushResultStore;
use OCA\Tripbook\Db\TripRouteStore;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IDBConnection;
use OCP\User\Events\UserDeletedEvent;

/**
 * Deletes every row of a deleted user from all the app's tables, in one transaction. The
 * photo files live in the user's Files, which Nextcloud deletes with the user. Queued travel
 * jobs of the user find nothing to do and end.
 *
 * @template-implements IEventListener<Event>
 */
final class UserDeletedListener implements IEventListener {
	/** Every table of the app; all have a user_id column. */
	public const array TABLES = [
		'tripbook_memberships',
		'tripbook_photos',
		'tripbook_places',
		'tripbook_collections',
		'tripbook_categories',
		'tripbook_trips',
		'tripbook_trip_shares',
		TripRouteStore::TABLE,
		'tripbook_trip_checklists',
		'tripbook_checklist_templates',
		'tripbook_trip_bookings',
		'tripbook_trip_expenses',
		'tripbook_trip_photos',
		'tripbook_stops',
		'tripbook_travel',
		PushResultStore::TABLE,
		'tripbook_clients',
		AutofillRequestRepository::TABLE,
		'tripbook_users',
	];

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly IDBConnection $connection,
	) {
	}

	#[\Override]
	public function handle(Event $event): void {
		if (!$event instanceof UserDeletedEvent) {
			return;
		}
		$userId = $event->getUid();

		$this->connection->beginTransaction();
		try {
			foreach (self::TABLES as $table) {
				$qb = $this->connection->getQueryBuilder();
				$qb->delete($table)
					->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
					->executeStatement();
			}
			$this->connection->commit();
		} catch (\Throwable $e) {
			$this->connection->rollBack();
			throw $e;
		}
	}
}
