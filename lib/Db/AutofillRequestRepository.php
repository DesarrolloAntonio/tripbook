<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Db;

use OCP\AppFramework\Db\DoesNotExistException;
use OCP\DB\QueryBuilder\IQueryBuilder;

/**
 * @template-extends AssignedIdRepository<AutofillRequest>
 */
final class AutofillRequestRepository extends AssignedIdRepository {
	public const string entityClass = AutofillRequest::class;
	public const string TABLE = 'tripbook_autofill';

	public function find(string $id): ?AutofillRequest {
		return $this->first(['id' => $id]);
	}

	public function findOwned(string $userId, string $id): ?AutofillRequest {
		return $this->first(['userId' => $userId, 'id' => $id]);
	}

	/** The user's most recent finished draft for the search, of any age. */
	public function findLatestDone(string $userId, string $query, string $lang): ?AutofillRequest {
		return $this->first(
			['userId' => $userId, 'query' => $query, 'lang' => $lang, 'status' => AutofillRequest::DONE],
			['createdAt' => \SortDirection::Descending],
		);
	}

	public function deleteCreatedBefore(\DateTimeImmutable $cutoff): void {
		$qb = $this->connection->getQueryBuilder();
		$qb->delete(self::TABLE)
			->where($qb->expr()->lt('created_at', $qb->createNamedParameter($cutoff, IQueryBuilder::PARAM_DATETIME_IMMUTABLE)))
			->executeStatement();
	}

	/**
	 * @param array<string, string> $criteria
	 * @param array<string, \SortDirection> $orderBy
	 */
	private function first(array $criteria, array $orderBy = []): ?AutofillRequest {
		try {
			return $this->findOneBy($criteria, $orderBy);
		} catch (DoesNotExistException) {
			return null;
		}
	}
}
