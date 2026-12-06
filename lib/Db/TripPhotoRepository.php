<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Db;

use OCP\DB\QueryBuilder\IQueryBuilder;

/**
 * @template-extends SyncRepository<TripPhoto>
 */
final class TripPhotoRepository extends SyncRepository {
	public const string entityClass = TripPhoto::class;

	/** @return list<TripPhoto> the trip's live photos (hidden ones included), ordered by id */
	public function findLiveByTrip(string $userId, string $tripId): array {
		return self::live($this->findBy(['userId' => $userId, 'tripId' => $tripId], ['id' => \SortDirection::Ascending]));
	}

	/**
	 * @param \Traversable<TripPhoto> $photos
	 * @return list<TripPhoto>
	 */
	private static function live(\Traversable $photos): array {
		return array_values(array_filter(iterator_to_array($photos, false), static fn (TripPhoto $photo): bool => !$photo->deleted));
	}

	/** @return list<TripPhoto> the stop's live photos (hidden ones included), ordered by id */
	public function findLiveByStop(string $userId, string $stopId): array {
		return self::live($this->findBy(['userId' => $userId, 'stopId' => $stopId], ['id' => \SortDirection::Ascending]));
	}

	/**
	 * The trip's live photos (hidden ones included) of these files, keyed by file id.
	 *
	 * @param list<int> $fileIds
	 * @return array<int, TripPhoto>
	 */
	public function findLiveByTripAndFiles(string $userId, string $tripId, array $fileIds): array {
		$byFile = [];
		foreach (array_chunk($fileIds, self::MAX_BATCH) as $chunk) {
			foreach ($this->findBy(['userId' => $userId, 'tripId' => $tripId, 'fileId' => $chunk]) as $photo) {
				if (!$photo->deleted) {
					$byFile[$photo->fileId] = $photo;
				}
			}
		}
		return $byFile;
	}

	/**
	 * Visible photos of each of the user's trips: how many, and when the first and the last were
	 * taken. Trips without visible photos are absent.
	 *
	 * @return array<string, array{photoCount: int, firstTakenAt: ?string, lastTakenAt: ?string}> by trip id
	 */
	public function summaries(string $userId): array {
		$qb = $this->connection->getQueryBuilder();
		$qb->select('trip_id')
			->selectAlias($qb->func()->count('*'), 'photo_count')
			->selectAlias($qb->func()->min('taken_at'), 'first_taken_at')
			->selectAlias($qb->func()->max('taken_at'), 'last_taken_at')
			->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('deleted', $qb->createNamedParameter(false, IQueryBuilder::PARAM_BOOL)))
			->andWhere($qb->expr()->eq('hidden', $qb->createNamedParameter(false, IQueryBuilder::PARAM_BOOL)))
			->groupBy('trip_id');
		$result = $qb->executeQuery();
		$summaries = [];
		while (($row = $result->fetchAssociative()) !== false) {
			$summaries[(string)$row['trip_id']] = [
				'photoCount' => (int)$row['photo_count'],
				'firstTakenAt' => $row['first_taken_at'] === null ? null : (string)$row['first_taken_at'],
				'lastTakenAt' => $row['last_taken_at'] === null ? null : (string)$row['last_taken_at'],
			];
		}
		$result->closeCursor();
		return $summaries;
	}
}
