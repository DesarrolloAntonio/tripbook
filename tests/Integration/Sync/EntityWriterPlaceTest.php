<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Integration\Sync;

use OCA\Tripbook\Db\Place;
use OCA\Tripbook\Db\PlaceRepository;
use OCA\Tripbook\Sync\ApplyResult;
use OCA\Tripbook\Sync\EntityWriter;
use OCA\Tripbook\Sync\Mutation;
use OCA\Tripbook\Sync\VersionClock;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\Server;
use PHPUnit\Framework\TestCase;

final class EntityWriterPlaceTest extends TestCase {
	private IDBConnection $connection;
	private EntityWriter $writer;
	private PlaceRepository $places;
	private VersionClock $clock;
	private string $userId;
	private string $otherUserId;

	protected function setUp(): void {
		$this->connection = Server::get(IDBConnection::class);
		$this->writer = Server::get(EntityWriter::class);
		$this->places = Server::get(PlaceRepository::class);
		$this->clock = Server::get(VersionClock::class);
		$suffix = bin2hex(random_bytes(6));
		$this->userId = 'ewtest-' . $suffix;
		$this->otherUserId = 'ewtest-other-' . $suffix;
	}

	protected function tearDown(): void {
		while ($this->connection->inTransaction()) {
			$this->connection->rollBack();
		}
		foreach (['tripbook_places', 'tripbook_users'] as $table) {
			$qb = $this->connection->getQueryBuilder();
			$qb->delete($table)
				->where($qb->expr()->in('user_id', $qb->createNamedParameter([$this->userId, $this->otherUserId], IQueryBuilder::PARAM_STR_ARRAY)))
				->executeStatement();
		}
	}

	private function uuid(): string {
		$hex = bin2hex(random_bytes(16));
		$hex[12] = '7';
		$hex[16] = dechex(8 | (hexdec($hex[16]) & 3));
		return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' . substr($hex, 12, 4) . '-' . substr($hex, 16, 4) . '-' . substr($hex, 20);
	}

	/** @param array<string, mixed> $fields */
	private function upsert(string $id, array $fields, ?int $baseVersion = null, ?string $userId = null, bool $abortOnConflict = false): ApplyResult {
		return $this->writer->apply($userId ?? $this->userId, new Mutation('place', $id, 'upsert', $baseVersion, $fields), $abortOnConflict);
	}

	private function delete(string $id, ?string $userId = null): ApplyResult {
		return $this->writer->apply($userId ?? $this->userId, new Mutation('place', $id, 'delete', null, []));
	}

	private function load(string $id, ?string $userId = null): Place {
		$place = $this->places->findOwned($userId ?? $this->userId, $id);
		$this->assertNotNull($place);
		return $place;
	}

	/** Creates a place and moves the clock to version 4 with three server edits of locationText. */
	private function placeAtVersionFour(): string {
		$id = $this->uuid();
		$this->assertSame('applied', $this->upsert($id, ['name' => 'Original', 'description' => 'd0', 'rating' => 2])->status);
		foreach (['a', 'b', 'c'] as $i => $text) {
			$result = $this->upsert($id, ['locationText' => $text], $i + 1);
			$this->assertSame('applied', $result->status);
		}
		$this->assertSame(4, $this->load($id)->version);
		return $id;
	}

	public function testCreateStampsVersionAndFieldVersions(): void {
		$id = $this->uuid();
		$result = $this->upsert($id, ['name' => '  Castle ', 'tags' => ['medieval'], 'latitude' => 41.5, 'longitude' => -3.25]);

		$this->assertSame('applied', $result->status);
		$this->assertSame(1, $result->version);
		$this->assertNull($result->reason);
		$this->assertSame([], $result->conflictFields);
		$this->assertNotNull($result->server);
		$this->assertSame($id, $result->server['id']);
		$this->assertSame('Castle', $result->server['name']);
		$this->assertSame('general', $result->server['category']);
		$this->assertSame('planned', $result->server['status']);
		$this->assertFalse($result->server['deleted']);
		$this->assertArrayNotHasKey('userId', $result->server);
		$this->assertArrayNotHasKey('fieldVersions', $result->server);

		$place = $this->load($id);
		$this->assertSame(1, $place->version);
		$this->assertSame(['name' => 1, 'tags' => 1, 'latitude' => 1, 'longitude' => 1], $place->fieldVersions);
		$this->assertSame('Castle', $place->name);
		$this->assertSame(['medieval'], $place->tags);
		$this->assertFalse($place->deleted);
		$this->assertSame(1, $this->clock->current($this->userId));

		// Timestamps are server-set and serialized.
		$this->assertIsString($result->server['createdAt']);
		$this->assertSame($result->server['createdAt'], $result->server['updatedAt']);
	}

	public function testNonOverlappingFieldsMerge(): void {
		$id = $this->placeAtVersionFour();
		// The web changes the description at v5.
		$web = $this->upsert($id, ['description' => 'from web'], 4);
		$this->assertSame('applied', $web->status);
		$this->assertSame(5, $web->version);

		// The phone, still at v4, changes the rating.
		$phone = $this->upsert($id, ['rating' => 5], 4);
		$this->assertSame('applied', $phone->status);
		$this->assertSame(6, $phone->version);
		$this->assertSame([], $phone->conflictFields);
		$this->assertNotNull($phone->server);
		$this->assertSame('from web', $phone->server['description']);
		$this->assertSame(5, $phone->server['rating']);

		$place = $this->load($id);
		$this->assertSame('from web', $place->description);
		$this->assertSame(5, $place->rating);
		$this->assertSame(6, $place->version);
		$this->assertSame(5, $place->fieldVersions['description']);
		$this->assertSame(6, $place->fieldVersions['rating']);
	}

	public function testOverlappingFieldReportsConflict(): void {
		$id = $this->placeAtVersionFour();
		$this->assertSame('applied', $this->upsert($id, ['name' => 'Web name'], 4)->status);

		$phone = $this->upsert($id, ['name' => 'Phone name', 'rating' => 4, 'description' => 'phone'], 4);
		$this->assertSame('conflict', $phone->status);
		$this->assertSame(['name'], $phone->conflictFields);
		$this->assertSame(6, $phone->version);
		$this->assertNotNull($phone->server);
		$this->assertSame('Web name', $phone->server['name']);
		$this->assertSame(4, $phone->server['rating']);
		$this->assertSame('phone', $phone->server['description']);
		$this->assertSame(6, $phone->server['version']);

		$place = $this->load($id);
		$this->assertSame('Web name', $place->name);
		$this->assertSame(4, $place->rating);
		$this->assertSame(5, $place->fieldVersions['name']);
		$this->assertSame(6, $place->fieldVersions['rating']);
	}

	public function testEqualValueIsNotAConflict(): void {
		$id = $this->placeAtVersionFour();
		$this->assertSame(5, $this->upsert($id, ['name' => 'X'], 4)->version);

		$phone = $this->upsert($id, ['name' => 'X'], 4);
		$this->assertSame('applied', $phone->status);
		$this->assertSame([], $phone->conflictFields);
		$this->assertSame(5, $phone->version);
		$this->assertSame(5, $this->clock->current($this->userId));
		$this->assertSame('X', $this->load($id)->name);
	}

	public function testConflictWithNothingElseToApplyDoesNotConsumeVersion(): void {
		$id = $this->placeAtVersionFour();
		$this->upsert($id, ['name' => 'Web name'], 4);
		$phone = $this->upsert($id, ['name' => 'Phone name'], 4);
		$this->assertSame('conflict', $phone->status);
		$this->assertSame(5, $phone->version);
		$this->assertSame(5, $this->clock->current($this->userId));
	}

	public function testNullBaseVersionConflictsOnDifferingFieldsOnly(): void {
		$id = $this->uuid();
		$this->upsert($id, ['name' => 'Same', 'rating' => 2]);
		$result = $this->upsert($id, ['name' => 'Same', 'rating' => 3, 'description' => 'new']);
		$this->assertSame('conflict', $result->status);
		$this->assertSame(['rating', 'description'], $result->conflictFields);
		$this->assertSame(1, $result->version);
		$place = $this->load($id);
		$this->assertSame(2, $place->rating);
		$this->assertNull($place->description);
	}

	public function testNoOpUpsertDoesNotConsumeVersion(): void {
		$id = $this->uuid();
		$this->upsert($id, ['name' => 'Same', 'tags' => ['a']]);
		$result = $this->upsert($id, ['name' => ' Same ', 'tags' => ['a']], 1);
		$this->assertSame('applied', $result->status);
		$this->assertSame(1, $result->version);
		$this->assertSame(1, $this->clock->current($this->userId));
		// Replaying the creation (same id, same user) is idempotent too.
		$this->assertSame(1, $this->upsert($id, ['name' => 'Same'])->version);
	}

	public function testUnchangedFieldsKeepTheirFieldVersion(): void {
		$id = $this->uuid();
		$this->upsert($id, ['name' => 'Same', 'rating' => 2]);
		$this->upsert($id, ['name' => 'Same', 'rating' => 3], 1);
		$this->assertSame(['name' => 1, 'rating' => 2], $this->load($id)->fieldVersions);
	}

	public function testUpsertOnTombstoneIsRejected(): void {
		$id = $this->uuid();
		$this->upsert($id, ['name' => 'Gone']);
		$this->assertSame('applied', $this->delete($id)->status);

		$result = $this->upsert($id, ['name' => 'Back'], 1);
		$this->assertSame('rejected', $result->status);
		$this->assertSame('deleted', $result->reason);
		$this->assertNotNull($result->server);
		$this->assertTrue($result->server['deleted']);
		$place = $this->load($id);
		$this->assertTrue($place->deleted);
		$this->assertSame('Gone', $place->name);
		$this->assertSame(2, $this->clock->current($this->userId));
	}

	public function testUpsertWithBaseVersionOnMissingRowIsDeleted(): void {
		// The client saw a server version of a row that no longer exists (tombstone purged).
		$id = $this->uuid();
		$result = $this->upsert($id, ['name' => 'Back'], 3);
		$this->assertSame('rejected', $result->status);
		$this->assertSame('deleted', $result->reason);
		$this->assertNull($result->server);
		$this->assertNull($result->version);
		$this->assertNull($this->places->findOwned($this->userId, $id));
		$this->assertSame(0, $this->clock->current($this->userId));

		// A create (base version null) still creates.
		$this->assertSame('applied', $this->upsert($id, ['name' => 'New'])->status);
	}

	public function testOtherUsersIdLooksNotFound(): void {
		$id = $this->uuid();
		$this->upsert($id, ['name' => 'Mine'], null, $this->otherUserId);

		foreach ([$this->upsert($id, ['name' => 'Stolen']), $this->delete($id)] as $result) {
			$this->assertSame('rejected', $result->status);
			$this->assertSame('not_found', $result->reason);
			$this->assertNull($result->server);
			$this->assertNull($result->version);
		}
		// With a base version it looks like a purged tombstone, exactly as for an unknown id.
		$withBase = $this->upsert($id, ['name' => 'Stolen'], 1);
		$this->assertSame('rejected', $withBase->status);
		$this->assertSame('deleted', $withBase->reason);
		$this->assertNull($withBase->server);
		$other = $this->load($id, $this->otherUserId);
		$this->assertSame('Mine', $other->name);
		$this->assertFalse($other->deleted);
		$this->assertSame(0, $this->clock->current($this->userId));
	}

	public function testDeleteIsAlwaysApplied(): void {
		$id = $this->placeAtVersionFour();
		$this->upsert($id, ['name' => 'Web edit'], 4);

		// The phone deletes with a stale base version: the delete still wins.
		$result = $this->writer->apply($this->userId, new Mutation('place', $id, 'delete', 1, []));
		$this->assertSame('applied', $result->status);
		$this->assertSame(6, $result->version);
		$this->assertNotNull($result->server);
		$this->assertTrue($result->server['deleted']);
		$place = $this->load($id);
		$this->assertTrue($place->deleted);
		$this->assertSame(6, $place->version);

		// Deleting again is applied with the tombstone's version and consumes nothing.
		$again = $this->delete($id);
		$this->assertSame('applied', $again->status);
		$this->assertSame(6, $again->version);
		$this->assertSame(6, $this->clock->current($this->userId));
	}

	public function testDeleteOfUnknownIdIsNotFound(): void {
		$result = $this->delete($this->uuid());
		$this->assertSame('rejected', $result->status);
		$this->assertSame('not_found', $result->reason);
	}

	public function testInvalidIdRejected(): void {
		foreach (['not-a-uuid', strtoupper($this->uuid()), '01890a5d-ac96-474b-bcce-b302099a8057'] as $id) {
			foreach ([$this->upsert($id, ['name' => 'x']), $this->delete($id)] as $result) {
				$this->assertSame('rejected', $result->status);
				$this->assertSame('invalid_id', $result->reason);
			}
		}
		$this->assertSame(0, $this->clock->current($this->userId));
	}

	public function testValidationRejected(): void {
		$result = $this->upsert($this->uuid(), ['name' => 'x', 'rating' => 9, 'colour' => 'red']);
		$this->assertSame('rejected', $result->status);
		$this->assertSame('validation', $result->reason);
		$this->assertNull($result->version);
		$this->assertNotNull($result->server);
		$this->assertIsArray($result->server['errors']);
		$this->assertArrayHasKey('rating', $result->server['errors']);
		$this->assertArrayHasKey('colour', $result->server['errors']);
		$this->assertSame(0, $this->clock->current($this->userId));
	}

	public function testUnknownTypeOrOpRejected(): void {
		$type = $this->writer->apply($this->userId, new Mutation('spaceship', $this->uuid(), 'upsert', null, ['name' => 'x']));
		$this->assertSame('rejected', $type->status);
		$this->assertSame('validation', $type->reason);
		$this->assertNotNull($type->server);
		$this->assertIsArray($type->server['errors']);
		$this->assertArrayHasKey('type', $type->server['errors']);

		$op = $this->writer->apply($this->userId, new Mutation('place', $this->uuid(), 'merge', null, ['name' => 'x']));
		$this->assertSame('rejected', $op->status);
		$this->assertNotNull($op->server);
		$this->assertIsArray($op->server['errors']);
		$this->assertArrayHasKey('op', $op->server['errors']);
	}

	public function testAbortOnConflictChangesNothing(): void {
		$id = $this->placeAtVersionFour();
		$this->upsert($id, ['name' => 'Web name'], 4);

		$result = $this->upsert($id, ['name' => 'Phone name', 'rating' => 5], 4, null, true);
		$this->assertSame('conflict', $result->status);
		$this->assertSame(['name'], $result->conflictFields);
		$this->assertSame(5, $result->version);
		$this->assertNotNull($result->server);
		$this->assertSame('Web name', $result->server['name']);
		$this->assertSame(2, $result->server['rating']);

		$place = $this->load($id);
		$this->assertSame(2, $place->rating);
		$this->assertSame(5, $place->version);
		$this->assertSame(5, $this->clock->current($this->userId));
		$this->assertFalse($this->connection->inTransaction());
	}

	public function testCoupledCoordinatesConflictTogether(): void {
		$id = $this->uuid();
		$this->upsert($id, ['name' => 'x', 'latitude' => 1.0, 'longitude' => 2.0]);
		$this->upsert($id, ['longitude' => 3.0], 1);

		$result = $this->upsert($id, ['latitude' => 10.0, 'longitude' => 20.0], 1);
		$this->assertSame('conflict', $result->status);
		$this->assertSame(['latitude', 'longitude'], $result->conflictFields);
		$place = $this->load($id);
		$this->assertSame(1.0, $place->latitude);
		$this->assertSame(3.0, $place->longitude);
	}

	public function testUpdateBumpsUpdatedAtButNotCreatedAt(): void {
		$id = $this->uuid();
		$created = $this->upsert($id, ['name' => 'x']);
		$place = $this->load($id);
		$place->updatedAt = new \DateTimeImmutable('2000-01-01 00:00:00');
		$this->places->update($place);

		$updated = $this->upsert($id, ['name' => 'y'], 1);
		$this->assertNotNull($created->server);
		$this->assertNotNull($updated->server);
		$this->assertSame($created->server['createdAt'], $updated->server['createdAt']);
		$this->assertNotSame('2000-01-01T00:00:00+00:00', $updated->server['updatedAt']);
	}
}
