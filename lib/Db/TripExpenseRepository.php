<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Db;

use OCP\DB\QueryBuilder\IQueryBuilder;

/**
 * @template-extends SyncRepository<TripExpense>
 */
final class TripExpenseRepository extends SyncRepository {
	public const string entityClass = TripExpense::class;

	/** @return list<TripExpense> */
	public function findLiveByTrip(string $userId, string $tripId): array {
		$expenses = array_values(array_filter(
			iterator_to_array($this->findBy(['userId' => $userId, 'tripId' => $tripId]), false),
			static fn (TripExpense $expense): bool => !$expense->deleted,
		));
		usort($expenses, static fn (TripExpense $a, TripExpense $b): int => [
			$a->date ?? '9999-99-99',
			$a->position,
			$a->createdAt,
			$a->id,
		] <=> [
			$b->date ?? '9999-99-99',
			$b->position,
			$b->createdAt,
			$b->id,
		]);
		return $expenses;
	}

	/** @return list<TripExpense> */
	public function findLiveByBooking(string $userId, string $bookingId): array {
		return array_values(array_filter(
			iterator_to_array($this->findBy(['userId' => $userId, 'bookingId' => $bookingId]), false),
			static fn (TripExpense $expense): bool => !$expense->deleted,
		));
	}

	public function findOwnedInTrip(string $userId, string $tripId, string $expenseId): ?TripExpense {
		$expense = $this->findOwned($userId, $expenseId);
		if ($expense === null || $expense->deleted || $expense->tripId !== $tripId) {
			return null;
		}
		return $expense;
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
