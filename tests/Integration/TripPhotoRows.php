<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Integration;

use OCA\Tripbook\Db\TripPhoto;
use OCA\Tripbook\Db\TripPhotoRepository;
use OCA\Tripbook\Sync\Uuid;
use OCA\Tripbook\Sync\VersionClock;
use OCP\IDBConnection;
use OCP\Server;

/** Trip photos stored the way the importer stores them, for tests that do not need real files. */
final class TripPhotoRows {
	public static function insert(string $userId, string $tripId, int $fileId = 42, ?string $takenAt = '2026-08-12T10:00:00', ?float $latitude = null, ?float $longitude = null): string {
		$photo = new TripPhoto();
		$photo->id = Uuid::v7();
		$photo->userId = $userId;
		$photo->tripId = $tripId;
		$photo->fileId = $fileId;
		$photo->takenAt = $takenAt;
		$photo->latitude = $latitude;
		$photo->longitude = $longitude;
		$connection = Server::get(IDBConnection::class);
		$connection->beginTransaction();
		$photo->version = Server::get(VersionClock::class)->next($userId);
		$photo->fieldVersions = [];
		$photo->createdAt = new \DateTimeImmutable();
		$photo->updatedAt = new \DateTimeImmutable();
		Server::get(TripPhotoRepository::class)->insert($photo);
		$connection->commit();
		return $photo->id;
	}
}
