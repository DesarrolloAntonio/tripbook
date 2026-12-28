<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Db;

use OCP\DB\QueryBuilder\IQueryBuilder;

/**
 * @template-extends SyncRepository<TripBooking>
 */
final class TripBookingRepository extends SyncRepository {
	public const string entityClass = TripBooking::class;

	/** @return list<TripBooking> */
	public function findLiveByTrip(string $userId, string $tripId): array {
		$bookings = array_values(array_filter(
			iterator_to_array($this->findBy(['userId' => $userId, 'tripId' => $tripId]), false),
			static fn (TripBooking $booking): bool => !$booking->deleted,
		));
		usort($bookings, static fn (TripBooking $a, TripBooking $b): int => [
			$a->startDate ?? '9999-99-99',
			$a->startTime ?? '99:99',
			$a->position,
			$a->createdAt,
			$a->id,
		] <=> [
			$b->startDate ?? '9999-99-99',
			$b->startTime ?? '99:99',
			$b->position,
			$b->createdAt,
			$b->id,
		]);
		return $bookings;
	}

	public function findOwnedInTrip(string $userId, string $tripId, string $bookingId): ?TripBooking {
		$booking = $this->findOwned($userId, $bookingId);
		if ($booking === null || $booking->deleted || $booking->tripId !== $tripId) {
			return null;
		}
		return $booking;
	}

	public function countLiveByTrip(string $userId, string $tripId): int {
		$qb = $this->connection->getQueryBuilder();
		$qb->select($qb->func()->count('*'))
			->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('trip_id', $qb->createNamedParameter($tripId)))
			->andWhere($qb->expr()->eq('deleted', $qb->createNamedParameter(false, IQueryBuilder::PARAM_BOOL)));
		$result = $qb->executeQuery();
		$count = (int)$result->fetchOne();
		$result->closeCursor();
		return $count;
	}
}
