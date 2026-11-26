<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Integration\Sync;

use OCA\Tripbook\Db\CollectionRepository;
use OCA\Tripbook\Db\MembershipRepository;
use OCA\Tripbook\Db\PlaceRepository;
use OCA\Tripbook\Sync\ApplyResult;
use OCA\Tripbook\Sync\EntityWriter;
use OCA\Tripbook\Sync\Mutation;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\Server;
use PHPUnit\Framework\TestCase;

final class EntityWriterCollectionTest extends TestCase {
	private IDBConnection $connection;
	private EntityWriter $writer;
	private MembershipRepository $memberships;
	private string $userId;
	private string $otherUserId;

	protected function setUp(): void {
		$this->connection = Server::get(IDBConnection::class);
		$this->writer = Server::get(EntityWriter::class);
		$this->memberships = Server::get(MembershipRepository::class);
		$suffix = bin2hex(random_bytes(6));
		$this->userId = 'ewcoll-' . $suffix;
		$this->otherUserId = 'ewcoll-other-' . $suffix;
	}

	protected function tearDown(): void {
		while ($this->connection->inTransaction()) {
			$this->connection->rollBack();
		}
		foreach (['tripbook_memberships', 'tripbook_collections', 'tripbook_places', 'tripbook_users'] as $table) {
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
	private function upsert(string $type, string $id, array $fields, ?string $userId = null): ApplyResult {
		return $this->writer->apply($userId ?? $this->userId, new Mutation($type, $id, 'upsert', null, $fields));
	}

	private function delete(string $type, string $id): ApplyResult {
		return $this->writer->apply($this->userId, new Mutation($type, $id, 'delete', null, []));
	}

	private function place(?string $userId = null): string {
		$id = $this->uuid();
		$this->assertSame('applied', $this->upsert('place', $id, ['name' => 'P'], $userId)->status);
		return $id;
	}

	private function collection(?string $userId = null): string {
		$id = $this->uuid();
		$this->assertSame('applied', $this->upsert('collection', $id, ['name' => 'C'], $userId)->status);
		return $id;
	}

	private function link(string $placeId, string $collectionId, ?string $id = null): ApplyResult {
		return $this->upsert('membership', $id ?? $this->uuid(), ['placeId' => $placeId, 'collectionId' => $collectionId]);
	}

	public function testCollectionValidationAndUpdate(): void {
		$id = $this->uuid();
		$this->assertSame('validation', $this->upsert('collection', $id, [])->reason);
		$this->assertSame('validation', $this->upsert('collection', $id, ['name' => '   '])->reason);
		$this->assertSame('validation', $this->upsert('collection', $id, ['name' => str_repeat('a', 256)])->reason);
		$this->assertSame('validation', $this->upsert('collection', $id, ['name' => 'x', 'color' => 'red'])->reason);

		$created = $this->upsert('collection', $id, ['name' => '  Norte  ', 'description' => 'd']);
		$this->assertSame('applied', $created->status);
		$this->assertSame('Norte', $created->server['name'] ?? null);
		$updated = $this->writer->apply($this->userId, new Mutation('collection', $id, 'upsert', $created->version, ['description' => null]));
		$this->assertSame('applied', $updated->status);
		$this->assertNull($updated->server['description']);
		$this->assertSame('Norte', $updated->server['name'] ?? null);
	}

	public function testMembershipRequiresOwnLiveParents(): void {
		$place = $this->place();
		$collection = $this->collection();
		$otherPlace = $this->place($this->otherUserId);
		$otherCollection = $this->collection($this->otherUserId);

		foreach ([[$otherPlace, $collection], [$place, $otherCollection], [$this->uuid(), $collection], [$place, $this->uuid()]] as [$p, $c]) {
			$result = $this->link($p, $c);
			$this->assertSame('rejected', $result->status);
			$this->assertSame('not_found', $result->reason);
			$this->assertNull($result->server);
		}

		$this->delete('collection', $collection);
		$this->assertSame('not_found', $this->link($place, $collection)->reason);
		$liveCollection = $this->collection();
		$this->delete('place', $place);
		$this->assertSame('not_found', $this->link($place, $liveCollection)->reason);

		$okPlace = $this->place();
		$ok = $this->link($okPlace, $liveCollection);
		$this->assertSame('applied', $ok->status);
		$this->assertSame($okPlace, $ok->server['placeId'] ?? null);

		$bad = $this->upsert('membership', $this->uuid(), ['placeId' => $okPlace]);
		$this->assertSame('validation', $bad->reason);
	}

	public function testMembershipFieldsAreImmutable(): void {
		$place = $this->place();
		$collection = $this->collection();
		$otherCollection = $this->collection();
		$id = $this->uuid();
		$created = $this->link($place, $collection, $id);
		$this->assertSame('applied', $created->status);

		$same = $this->link($place, $collection, $id);
		$this->assertSame('applied', $same->status);
		$this->assertSame($created->version, $same->version);

		$moved = $this->link($place, $otherCollection, $id);
		$this->assertSame('rejected', $moved->status);
		$this->assertSame('validation', $moved->reason);
		$this->assertSame(['collectionId' => 'is immutable'], $moved->server['errors'] ?? null);
	}

	public function testDuplicatePairReturnsExisting(): void {
		$place = $this->place();
		$collection = $this->collection();
		$firstId = $this->uuid();
		$first = $this->link($place, $collection, $firstId);
		$this->assertSame('applied', $first->status);

		$second = $this->link($place, $collection, $this->uuid());
		$this->assertSame('rejected', $second->status);
		$this->assertSame('duplicate', $second->reason);
		$this->assertNull($second->version);
		$this->assertSame($firstId, $second->server['id'] ?? null);
		$this->assertSame($first->server, $second->server);
	}

	public function testReAddAfterRemovalIsAllowed(): void {
		$place = $this->place();
		$collection = $this->collection();
		$oldId = $this->uuid();
		$this->assertSame('applied', $this->link($place, $collection, $oldId)->status);
		$removed = $this->delete('membership', $oldId);
		$this->assertSame('applied', $removed->status);

		$newId = $this->uuid();
		$readded = $this->link($place, $collection, $newId);
		$this->assertSame('applied', $readded->status);

		// Pull: the old id still reaches clients, as a tombstone.
		$keys = $this->memberships->findChangedKeys($this->userId, 0, null, PHP_INT_MAX, 100);
		$byId = [];
		foreach ($this->memberships->findOwnedByIds($this->userId, array_column($keys, 'id')) as $m) {
			$byId[$m->id] = $m->deleted;
		}
		ksort($byId);
		$expected = [$oldId => true, $newId => false];
		ksort($expected);
		$this->assertSame($expected, $byId);

		// And the live pair is unique again.
		$this->assertSame('duplicate', $this->link($place, $collection)->reason);
		$this->assertSame($newId, $this->memberships->findLivePair($this->userId, $place, $collection)?->id);
	}

	public function testDeletingCollectionTombstonesMembershipsWithSameVersion(): void {
		$collection = $this->collection();
		$p1 = $this->place();
		$p2 = $this->place();
		$m1 = $this->uuid();
		$m2 = $this->uuid();
		$this->link($p1, $collection, $m1);
		$this->link($p2, $collection, $m2);
		$otherCollection = $this->collection();
		$unrelated = $this->uuid();
		$this->link($p1, $otherCollection, $unrelated);

		$result = $this->delete('collection', $collection);
		$this->assertSame('applied', $result->status);
		foreach ([$m1, $m2] as $id) {
			$row = $this->memberships->findOwned($this->userId, $id);
			$this->assertNotNull($row);
			$this->assertTrue($row->deleted);
			$this->assertSame($result->version, $row->version);
		}
		$this->assertFalse($this->memberships->findOwned($this->userId, $unrelated)?->deleted);
	}

	public function testDeletingPlaceTombstonesMembershipsWithSameVersion(): void {
		$place = $this->place();
		$c1 = $this->collection();
		$c2 = $this->collection();
		$m1 = $this->uuid();
		$m2 = $this->uuid();
		$this->link($place, $c1, $m1);
		$this->link($place, $c2, $m2);

		$result = $this->delete('place', $place);
		$this->assertSame('applied', $result->status);
		foreach ([$m1, $m2] as $id) {
			$row = $this->memberships->findOwned($this->userId, $id);
			$this->assertNotNull($row);
			$this->assertTrue($row->deleted);
			$this->assertSame($result->version, $row->version);
		}
		$this->assertNull(Server::get(PlaceRepository::class)->findOwned($this->otherUserId, $place));
		$this->assertFalse(Server::get(CollectionRepository::class)->findOwned($this->userId, $c1)?->deleted);
	}
}
