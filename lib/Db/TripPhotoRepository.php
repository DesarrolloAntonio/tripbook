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
				if (!$photo->deleted && $photo->fileId !== null) {
					$byFile[$photo->fileId] = $photo;
				}
			}
		}
		return $byFile;
	}

	/**
	 * The trip's live photos (hidden ones included) referencing these external asset ids, keyed by external id.
	 *
	 * @param list<string> $externalIds
	 * @return array<string, TripPhoto>
	 */
	public function findLiveByTripAndExternal(string $userId, string $tripId, string $externalSource, array $externalIds): array {
		$byExternal = [];
		foreach (array_chunk($externalIds, self::MAX_BATCH) as $chunk) {
			foreach ($this->findBy(['userId' => $userId, 'tripId' => $tripId, 'externalSource' => $externalSource, 'externalId' => $chunk]) as $photo) {
				if (!$photo->deleted && $photo->externalId !== null) {
					$byExternal[$photo->externalId] = $photo;
				}
			}
		}
		return $byExternal;
	}

	/**
	 * Visible photos of each of the user's trips: how many, when the first and the last were
	 * taken, and the id of the first photo (in taken-at order, undated last). Trips without
	 * visible photos are absent.
	 *
	 * @return array<string, array{photoCount: int, firstTakenAt: ?string, lastTakenAt: ?string, firstPhotoId: ?string}> by trip id
	 */
	public function summaries(string $userId): array {
		$qb = $this->connection->getQueryBuilder();
		$qb->select('trip_id', 'id', 'taken_at')
			->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('deleted', $qb->createNamedParameter(false, IQueryBuilder::PARAM_BOOL)))
			->andWhere($qb->expr()->eq('hidden', $qb->createNamedParameter(false, IQueryBuilder::PARAM_BOOL)));
		$result = $qb->executeQuery();
		/** @var array<string, array{photoCount: int, firstTakenAt: ?string, lastTakenAt: ?string, firstPhotoId: string, firstPhotoTakenAt: ?string}> $acc */
		$acc = [];
		while (($row = $result->fetchAssociative()) !== false) {
			$tripId = (string)$row['trip_id'];
			$id = (string)$row['id'];
			$takenAt = $row['taken_at'] === null ? null : (string)$row['taken_at'];
			if (!isset($acc[$tripId])) {
				$acc[$tripId] = [
					'photoCount' => 1,
					'firstTakenAt' => $takenAt,
					'lastTakenAt' => $takenAt,
					'firstPhotoId' => $id,
					'firstPhotoTakenAt' => $takenAt,
				];
				continue;
			}
			$acc[$tripId]['photoCount']++;
			if ($takenAt !== null) {
				if ($acc[$tripId]['firstTakenAt'] === null || $takenAt < $acc[$tripId]['firstTakenAt']) {
					$acc[$tripId]['firstTakenAt'] = $takenAt;
				}
				if ($acc[$tripId]['lastTakenAt'] === null || $takenAt > $acc[$tripId]['lastTakenAt']) {
					$acc[$tripId]['lastTakenAt'] = $takenAt;
				}
			}
			if (self::isEarlier($takenAt, $id, $acc[$tripId]['firstPhotoTakenAt'], $acc[$tripId]['firstPhotoId'])) {
				$acc[$tripId]['firstPhotoId'] = $id;
				$acc[$tripId]['firstPhotoTakenAt'] = $takenAt;
			}
		}
		$result->closeCursor();
		$summaries = [];
		foreach ($acc as $tripId => $entry) {
			$summaries[$tripId] = [
				'photoCount' => $entry['photoCount'],
				'firstTakenAt' => $entry['firstTakenAt'],
				'lastTakenAt' => $entry['lastTakenAt'],
				'firstPhotoId' => $entry['firstPhotoId'],
			];
		}
		return $summaries;
	}

	private static function isEarlier(?string $takenAt, string $id, ?string $currentTakenAt, string $currentId): bool {
		if ($takenAt === $currentTakenAt) {
			return $id < $currentId;
		}
		if ($takenAt === null) {
			return false;
		}
		return $currentTakenAt === null || $takenAt < $currentTakenAt;
	}
}
