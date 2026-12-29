<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Integration\Sync;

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

final class EntityWriterTripTest extends TestCase {
	private IDBConnection $connection;
	private EntityWriter $writer;
	private TripRepository $trips;
	private TripPhotoRepository $photos;
	private string $userId;

	protected function setUp(): void {
		$this->connection = Server::get(IDBConnection::class);
		$this->writer = Server::get(EntityWriter::class);
		$this->trips = Server::get(TripRepository::class);
		$this->photos = Server::get(TripPhotoRepository::class);
		$this->userId = 'ewtrip-' . bin2hex(random_bytes(6));
	}

	protected function tearDown(): void {
		while ($this->connection->inTransaction()) {
			$this->connection->rollBack();
		}
		foreach (['tripbook_trips', 'tripbook_trip_routes', 'tripbook_trip_photos', 'tripbook_stops', 'tripbook_checklist_templates', 'tripbook_users'] as $table) {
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

	private function photo(string $tripId, int $fileId = 42): string {
		return TripPhotoRows::insert($this->userId, $tripId, $fileId);
	}

	/**
	 * An update as a client that saw the current row sends it.
	 *
	 * @param array<string, mixed> $fields
	 */
	private function change(string $type, string $id, array $fields): ApplyResult {
		$repository = $type === 'trip' ? $this->trips : $this->photos;
		return $this->upsert($type, $id, $fields, $repository->findOwned($this->userId, $id)?->version);
	}

	private function tripVersion(string $tripId): int {
		return $this->trips->findOwned($this->userId, $tripId)?->version ?? -1;
	}

	public function testTripIsCreatedWithDefaultsUpdatedAndDeleted(): void {
		$id = Uuid::v7();
		$created = $this->upsert('trip', $id, ['name' => ' Iceland ', 'startDate' => '2026-08-12']);
		$this->assertSame(ApplyResult::APPLIED, $created->status);
		$this->assertSame(['name' => 'Iceland', 'startDate' => '2026-08-12', 'endDate' => null, 'notes' => null, 'coverPhotoId' => null, 'source' => null], array_intersect_key($created->server ?? [], array_flip(['name', 'startDate', 'endDate', 'notes', 'coverPhotoId', 'source'])));

		$updated = $this->upsert('trip', $id, ['notes' => 'Ring road'], $created->version);
		$this->assertSame('Ring road', $updated->server['notes'] ?? null);

		$this->assertSame(ApplyResult::APPLIED, $this->delete('trip', $id)->status);
		$this->assertTrue($this->trips->findOwned($this->userId, $id)?->deleted);
	}

	public function testDeletingTripTombstonesItsPhotos(): void {
		$tripId = $this->trip();
		$first = $this->photo($tripId, 1);
		$second = $this->photo($tripId, 2);

		$deleted = $this->delete('trip', $tripId);

		foreach ([$first, $second] as $photoId) {
			$photo = $this->photos->findOwned($this->userId, $photoId);
			$this->assertTrue($photo?->deleted);
			$this->assertSame($deleted->version, $photo?->version);
		}
	}

	public function testTripVersionFollowsItsPhotos(): void {
		$tripId = $this->trip();
		$photoId = $this->photo($tripId);

		$hidden = $this->change('tripPhoto', $photoId, ['hidden' => true]);
		$this->assertSame(ApplyResult::APPLIED, $hidden->status);
		$this->assertSame($hidden->version, $this->tripVersion($tripId));

		$deleted = $this->delete('tripPhoto', $photoId);
		$this->assertSame($deleted->version, $this->tripVersion($tripId));
	}

	public function testHidingCoverClearsIt(): void {
		$tripId = $this->trip();
		$photoId = $this->photo($tripId);
		$this->assertSame(ApplyResult::APPLIED, $this->change('trip', $tripId, ['coverPhotoId' => $photoId])->status);

		$hidden = $this->change('tripPhoto', $photoId, ['hidden' => true]);

		$trip = $this->trips->findOwned($this->userId, $tripId);
		$this->assertNull($trip?->coverPhotoId);
		$this->assertSame($hidden->version, $trip?->fieldVersions['coverPhotoId'] ?? null);
	}

	public function testDeletingCoverClearsIt(): void {
		$tripId = $this->trip();
		$photoId = $this->photo($tripId);
		$this->change('trip', $tripId, ['coverPhotoId' => $photoId]);

		$this->delete('tripPhoto', $photoId);

		$this->assertNull($this->trips->findOwned($this->userId, $tripId)?->coverPhotoId);
	}

	public function testCoverMustBeAVisiblePhotoOfTheTrip(): void {
		$tripId = $this->trip();
		$otherTripPhoto = $this->photo($this->trip());
		$hiddenPhoto = $this->photo($tripId);
		$this->change('tripPhoto', $hiddenPhoto, ['hidden' => true]);

		foreach ([$otherTripPhoto, $hiddenPhoto, Uuid::v7()] as $cover) {
			$result = $this->change('trip', $tripId, ['coverPhotoId' => $cover]);
			$this->assertSame(ApplyResult::REASON_VALIDATION, $result->reason);
			$this->assertArrayHasKey('coverPhotoId', (array)($result->server['errors'] ?? []));
		}
	}

	public function testClientsCannotCreateTripPhotosOrChangeServerFields(): void {
		$tripId = $this->trip();
		$this->assertSame(ApplyResult::REASON_VALIDATION, $this->upsert('tripPhoto', Uuid::v7(), ['hidden' => false])->reason);
		$photoId = $this->photo($tripId);
		$this->assertSame(ApplyResult::REASON_VALIDATION, $this->change('tripPhoto', $photoId, ['fileId' => 7])->reason);
	}

	public function testResendingIdenticalChecklistTemplateOrReorderedDayNotesDoesNotBurnVersionOrConflict(): void {
		// Regression test for MySQL 8 JSON key reordering (and reordered client maps).
		$templateId = Uuid::v7();
		$items = [
			['category' => 'Clothing', 'label' => 'Rain jacket', 'quantity' => 1],
			['category' => 'Tech', 'label' => 'Charger', 'quantity' => 2],
		];
		$created = $this->upsert('checklistTemplate', $templateId, ['name' => 'Packing', 'items' => $items]);
		$this->assertSame(ApplyResult::APPLIED, $created->status);

		// Resend identical items with same baseVersion: version must NOT advance.
		$replayed = $this->upsert('checklistTemplate', $templateId, ['items' => $items], $created->version);
		$this->assertSame(ApplyResult::APPLIED, $replayed->status);
		$this->assertSame($created->version, $replayed->version);

		// Resend identical items with an older baseVersion (0): equal values must NOT conflict.
		$staleSame = $this->upsert('checklistTemplate', $templateId, ['items' => $items], 0);
		$this->assertSame(ApplyResult::APPLIED, $staleSame->status);
		$this->assertSame($created->version, $staleSame->version);

		// Swapping list element order IS a real change and must advance the version.
		$reorderedList = $this->upsert('checklistTemplate', $templateId, ['items' => array_reverse($items)], $created->version);
		$this->assertSame(ApplyResult::APPLIED, $reorderedList->status);
		$this->assertGreaterThan((int)$created->version, (int)$reorderedList->version);

		// dayNotes sent with keys in a different order must NOT burn a version or conflict.
		$tripId = Uuid::v7();
		$tripCreated = $this->upsert('trip', $tripId, [
			'name' => 'Alps',
			'dayNotes' => ['2026-08-12' => 'Day 1', '2026-08-13' => 'Day 2'],
		]);
		$this->assertSame(ApplyResult::APPLIED, $tripCreated->status);

		$reorderedDays = $this->upsert('trip', $tripId, [
			'dayNotes' => ['2026-08-13' => 'Day 2', '2026-08-12' => 'Day 1'],
		], 0);
		$this->assertSame(ApplyResult::APPLIED, $reorderedDays->status);
		$this->assertSame($tripCreated->version, $reorderedDays->version);
	}
}
