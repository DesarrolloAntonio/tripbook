<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Integration;

use OCA\Tripbook\Db\Collection;
use OCA\Tripbook\Db\CollectionRepository;
use OCA\Tripbook\Sync\Uuid;
use OCA\Tripbook\Sync\VersionClock;
use OCP\IDBConnection;
use OCP\Server;

/** Many collections at once, for the tests of what is read or deleted in batches. */
final class CollectionRows {
	/**
	 * Stores $count collections of the user in one write: they share its version, as the rows
	 * of one push do.
	 *
	 * @return array{version: int, ids: list<string>} the ids in order
	 */
	public static function insert(string $userId, int $count, bool $deleted = false, \DateTimeImmutable $updatedAt = new \DateTimeImmutable()): array {
		$connection = Server::get(IDBConnection::class);
		$repository = Server::get(CollectionRepository::class);
		$connection->beginTransaction();
		$version = Server::get(VersionClock::class)->next($userId);
		$ids = [];
		for ($i = 0; $i < $count; $i++) {
			$collection = new Collection();
			$collection->id = $ids[] = Uuid::v7();
			$collection->userId = $userId;
			$collection->name = 'Collection ' . $i;
			$collection->version = $version;
			$collection->fieldVersions = [];
			$collection->deleted = $deleted;
			$collection->createdAt = $updatedAt;
			$collection->updatedAt = $updatedAt;
			$repository->insert($collection);
		}
		$connection->commit();
		sort($ids);
		return ['version' => $version, 'ids' => $ids];
	}
}
