<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Viajes contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Viajes\Db;

use OCP\AppFramework\Db\DoesNotExistException;

/**
 * @template-extends AssignedIdRepository<SyncClient>
 *
 * @psalm-suppress UnusedClass used by later tasks
 */
final class SyncClientRepository extends AssignedIdRepository {
	public const string entityClass = SyncClient::class;

	public function find(string $clientId): ?SyncClient {
		try {
			return $this->findOneBy(['clientId' => $clientId]);
		} catch (DoesNotExistException) {
			return null;
		}
	}
}
