<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Db;

use OCP\AppFramework\Db\DoesNotExistException;

/**
 * @template-extends AssignedIdRepository<TripBooking>
 */
final class TripBookingRepository extends AssignedIdRepository {
	public const string entityClass = TripBooking::class;

	/** @return list<TripBooking> */
	public function findByTrip(string $userId, string $tripId): array {
		$bookings = iterator_to_array($this->findBy(['userId' => $userId, 'tripId' => $tripId]), false);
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

	public function findOwned(string $userId, string $tripId, string $bookingId): ?TripBooking {
		try {
			return $this->findOneBy(['id' => $bookingId, 'userId' => $userId, 'tripId' => $tripId]);
		} catch (DoesNotExistException) {
			return null;
		}
	}

	public function deleteByTrip(string $userId, string $tripId): void {
		foreach ($this->findBy(['userId' => $userId, 'tripId' => $tripId]) as $booking) {
			$this->delete($booking);
		}
	}
}
