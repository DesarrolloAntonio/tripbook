<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Viajes contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Viajes\Db;

use OCP\AppFramework\Db\DoesNotExistException;
use OCP\DB\Exception;

/**
 * @template-extends AssignedIdRepository<UserState>
 *
 * @psalm-suppress UnusedClass used by later tasks
 */
final class UserStateRepository extends AssignedIdRepository {
	public const string entityClass = UserState::class;

	public function getOrCreate(string $userId): UserState {
		try {
			return $this->findOneBy(['userId' => $userId]);
		} catch (DoesNotExistException) {
		}

		$state = new UserState();
		$state->userId = $userId;
		try {
			return $this->insert($state);
		} catch (Exception $e) {
			if ($e->getReason() !== Exception::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
				throw $e;
			}
		}

		// Lost a race against a concurrent request: the row exists now.
		return $this->findOneBy(['userId' => $userId]);
	}
}
