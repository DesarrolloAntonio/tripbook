<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Integration\Sync;

use OCA\Tripbook\Db\StopRepository;
use OCA\Tripbook\Db\TripPhotoRepository;
use OCA\Tripbook\Db\TripRepository;
use OCA\Tripbook\Sync\ApplyResult;
use OCA\Tripbook\Sync\EntityWriter;
use OCA\Tripbook\Sync\Mutation;
use OCA\Tripbook\Sync\Uuid;
use OCA\Tripbook\Tests\Integration\TripPhotoRows;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\Server;
use PHPUnit\Framework\TestCase;

final class EntityWriterStopTest extends TestCase {
	private IDBConnection $connection;
	private EntityWriter $writer;
	private TripRepository $trips;
	private TripPhotoRepository $photos;
	private StopRepository $stops;
	private string $userId;

	protected function setUp(): void {
		$this->connection = Server::get(IDBConnection::class);
		$this->writer = Server::get(EntityWriter::class);
		$this->trips = Server::get(TripRepository::class);
		$this->photos = Server::get(TripPhotoRepository::class);
		$this->stops = Server::get(StopRepository::class);
		$this->userId = 'ewstop-' . bin2hex(random_bytes(6));
	}

	protected function tearDown(): void {
		while ($this->connection->inTransaction()) {
			$this->connection->rollBack();
		}
		foreach (['tripbook_trips', 'tripbook_trip_photos', 'tripbook_stops', 'tripbook_places', 'tripbook_users'] as $table) {
			$qb = $this->connection->getQueryBuilder();
			$qb->delete($table)
				->where($qb->expr()->eq('user_id', $qb->createNamedParameter($this->userId, IQueryBuilder::PARAM_STR)))
				->executeStatement();
		}
	}

	/** @param array<string, mixed> $fields */
	private function upsert(string $type, string $id, array $fields, ?int $baseVersion = null): ApplyResult {
		return $this->writer->apply($this->userId, new Mutation($type, $id, Mutation::UPSERT, $baseVersion, $fields));
	}

	private function delete(string $type, string $id): ApplyResult {
		return $this->writer->apply($this->userId, new Mutation($type, $id, Mutation::DELETE, null, []));
	}

	private function trip(): string {
		$id = Uuid::v7();
		$this->assertSame(ApplyResult::APPLIED, $this->upsert('trip', $id, ['name' => 'Iceland'])->status);
		return $id;
	}

	private function stop(string $tripId, ?string $name = null): string {
		$id = Uuid::v7();
		$this->assertSame(ApplyResult::APPLIED, $this->upsert('stop', $id, ['tripId' => $tripId, 'name' => $name])->status);
		return $id;
	}

	private function place(): string {
		$id = Uuid::v7();
		$this->assertSame(ApplyResult::APPLIED, $this->upsert('place', $id, ['name' => 'Geysir'])->status);
		return $id;
	}

	/** @param 'confirmed'|'rejected'|null $match */
	private function link(string $stopId, ?string $placeId, ?string $match): ApplyResult {
		return $this->upsert('stop', $stopId, ['placeId' => $placeId, 'match' => $match], $this->stops->findOwned($this->userId, $stopId)?->version);
	}

	private function moveTo(string $photoId, ?string $stopId): ApplyResult {
		return $this->upsert('tripPhoto', $photoId, ['stopId' => $stopId], $this->photos->findOwned($this->userId, $photoId)?->version);
	}

	public function testAStopIsCreatedInALiveTripOfTheUserAndStampsIt(): void {
		$tripId = $this->trip();

		$stopId = $this->stop($tripId, 'Geysir');

		$stop = $this->stops->findOwned($this->userId, $stopId);
		$this->assertSame('Geysir', $stop?->name);
		$this->assertSame($stop?->version, $this->trips->findOwned($this->userId, $tripId)?->version);
	}

	public function testAStopOfAnUnknownOrDeletedTripIsRefused(): void {
		$deletedTrip = $this->trip();
		$this->delete('trip', $deletedTrip);

		foreach ([Uuid::v7(), $deletedTrip] as $tripId) {
			$result = $this->upsert('stop', Uuid::v7(), ['tripId' => $tripId]);

			$this->assertSame(ApplyResult::REJECTED, $result->status);
			$this->assertSame(ApplyResult::REASON_NOT_FOUND, $result->reason);
		}
	}

	public function testRenamingAStopStampsItsTrip(): void {
		$tripId = $this->trip();
		$stopId = $this->stop($tripId);

		$result = $this->upsert('stop', $stopId, ['name' => 'Gullfoss'], $this->stops->findOwned($this->userId, $stopId)?->version);

		$this->assertSame(ApplyResult::APPLIED, $result->status);
		$this->assertSame('Gullfoss', $this->stops->findOwned($this->userId, $stopId)?->name);
		$this->assertSame($result->version, $this->trips->findOwned($this->userId, $tripId)?->version);
	}

	public function testAPhotoGoesToAStopOfItsOwnTripOnly(): void {
		$tripId = $this->trip();
		$photoId = TripPhotoRows::insert($this->userId, $tripId);
		$stopId = $this->stop($tripId);
		$stopElsewhere = $this->stop($this->trip());

		$this->assertSame(ApplyResult::APPLIED, $this->moveTo($photoId, $stopId)->status);
		$this->assertSame($stopId, $this->photos->findOwned($this->userId, $photoId)?->stopId);

		foreach ([$stopElsewhere, Uuid::v7()] as $wrongStop) {
			$refused = $this->moveTo($photoId, $wrongStop);
			$this->assertSame(ApplyResult::REASON_VALIDATION, $refused->reason);
			$this->assertSame(['errors' => ['stopId' => 'must be a stop of the same trip']], $refused->server);
		}

		$this->assertSame(ApplyResult::APPLIED, $this->moveTo($photoId, null)->status);
		$this->assertNull($this->photos->findOwned($this->userId, $photoId)?->stopId);
	}

	public function testDeletingAStopFreesItsPhotosInTheSameVersion(): void {
		$tripId = $this->trip();
		$photoId = TripPhotoRows::insert($this->userId, $tripId);
		$stopId = $this->stop($tripId);
		$this->moveTo($photoId, $stopId);

		$deleted = $this->delete('stop', $stopId);

		$photo = $this->photos->findOwned($this->userId, $photoId);
		$this->assertNull($photo?->stopId);
		$this->assertFalse($photo?->deleted);
		$this->assertSame($deleted->version, $photo?->version);
		$this->assertSame($deleted->version, $this->trips->findOwned($this->userId, $tripId)?->version);
	}

	public function testDeletingATripDeletesItsStopsInTheSameVersion(): void {
		$tripId = $this->trip();
		$stopId = $this->stop($tripId);
		$otherStop = $this->stop($this->trip());

		$deleted = $this->delete('trip', $tripId);

		$stop = $this->stops->findOwned($this->userId, $stopId);
		$this->assertTrue($stop?->deleted);
		$this->assertSame($deleted->version, $stop?->version);
		$this->assertFalse($this->stops->findOwned($this->userId, $otherStop)?->deleted);
	}

	public function testAStopTakesAPlaceOfTheUserAndForgetsIt(): void {
		$stopId = $this->stop($this->trip());
		$placeId = $this->place();

		$this->assertSame(ApplyResult::APPLIED, $this->link($stopId, $placeId, 'rejected')->status);
		$stop = $this->stops->findOwned($this->userId, $stopId);
		$this->assertSame([$placeId, 'rejected'], [$stop?->placeId, $stop?->match]);

		$this->assertSame(ApplyResult::APPLIED, $this->link($stopId, null, null)->status);
		$stop = $this->stops->findOwned($this->userId, $stopId);
		$this->assertSame([null, null], [$stop?->placeId, $stop?->match]);
	}

	public function testAStopDoesNotTakeAnUnknownOrDeletedPlace(): void {
		$stopId = $this->stop($this->trip());
		$deletedPlace = $this->place();
		$this->delete('place', $deletedPlace);

		foreach ([Uuid::v7(), $deletedPlace] as $placeId) {
			$result = $this->link($stopId, $placeId, 'confirmed');

			$this->assertSame(ApplyResult::REJECTED, $result->status);
			$this->assertSame(ApplyResult::REASON_NOT_FOUND, $result->reason);
		}
	}

	public function testDeletingAPlaceUnlinksItsStopsAndStampsTheirTripInTheSameVersion(): void {
		$tripId = $this->trip();
		$stopId = $this->stop($tripId);
		$placeId = $this->place();
		$this->link($stopId, $placeId, 'confirmed');

		$version = $this->delete('place', $placeId)->version;

		$stop = $this->stops->findOwned($this->userId, $stopId);
		$this->assertSame([null, null, $version], [$stop?->placeId, $stop?->match, $stop?->version]);
		$this->assertSame($version, $this->trips->findOwned($this->userId, $tripId)?->version);
	}
}
