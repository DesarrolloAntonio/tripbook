<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Integration\Db;

use OCA\Tripbook\Db\Collection;
use OCA\Tripbook\Db\CollectionRepository;
use OCA\Tripbook\Db\Membership;
use OCA\Tripbook\Db\MembershipRepository;
use OCA\Tripbook\Db\Photo;
use OCA\Tripbook\Db\PhotoRepository;
use OCA\Tripbook\Db\Place;
use OCA\Tripbook\Db\PlaceRepository;
use OCA\Tripbook\Db\SyncClient;
use OCA\Tripbook\Db\SyncClientRepository;
use OCA\Tripbook\Db\Travel;
use OCA\Tripbook\Db\TravelRepository;
use OCA\Tripbook\Db\UserStateRepository;
use OCP\IDBConnection;
use OCP\Server;
use PHPUnit\Framework\TestCase;

final class SchemaTest extends TestCase {
	private string $userId;
	private string $otherUserId;
	private string $clientId;

	protected function setUp(): void {
		$suffix = bin2hex(random_bytes(6));
		$this->userId = 'schematest-' . $suffix;
		$this->otherUserId = 'schematest-other-' . $suffix;
		$this->clientId = 'client-' . $suffix;
	}

	protected function tearDown(): void {
		$db = Server::get(IDBConnection::class);
		foreach (['tripbook_places', 'tripbook_collections', 'tripbook_memberships', 'tripbook_photos', 'tripbook_travel', 'tripbook_users', 'tripbook_clients'] as $table) {
			$qb = $db->getQueryBuilder();
			$qb->delete($table)
				->where($qb->expr()->in('user_id', $qb->createNamedParameter([$this->userId, $this->otherUserId], \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_STR_ARRAY)))
				->executeStatement();
		}
	}

	private function uuid(): string {
		$hex = bin2hex(random_bytes(16));
		return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' . substr($hex, 12, 4) . '-' . substr($hex, 16, 4) . '-' . substr($hex, 20);
	}

	private function place(string $userId, int $version, ?string $id = null): Place {
		$place = new Place();
		$place->id = $id ?? $this->uuid();
		$place->userId = $userId;
		$place->version = $version;
		$place->fieldVersions = ['name' => 3];
		$place->deleted = false;
		$place->createdAt = new \DateTimeImmutable('2026-01-02 03:04:05');
		$place->updatedAt = new \DateTimeImmutable('2026-01-03 03:04:05');
		$place->name = 'Old Town';
		$place->description = 'A walled town';
		$place->latitude = 45.1234567;
		$place->longitude = 7.6543219;
		$place->locationText = 'Old Town, North Province';
		$place->category = 'place';
		$place->status = 'planned';
		$place->rating = 4;
		$place->link = 'https://example.org';
		$place->sourceUrl = 'https://example.org/video';
		$place->tags = ['a', 'b'];
		$place->coverPhotoId = null;
		return $place;
	}

	public function testPlaceRoundTrip(): void {
		$repo = Server::get(PlaceRepository::class);
		$place = $this->place($this->userId, 5);
		$place->deleted = true;
		$repo->insert($place);

		$found = $repo->findOwned($this->userId, $place->id);
		$this->assertNotNull($found);
		$this->assertSame($place->id, $found->id);
		$this->assertSame($this->userId, $found->userId);
		$this->assertSame(5, $found->version);
		$this->assertSame(['name' => 3], $found->fieldVersions);
		$this->assertTrue($found->deleted);
		$this->assertEquals($place->createdAt, $found->createdAt);
		$this->assertEquals($place->updatedAt, $found->updatedAt);
		$this->assertSame('Old Town', $found->name);
		$this->assertSame('A walled town', $found->description);
		$this->assertSame(45.1234567, $found->latitude);
		$this->assertSame(7.6543219, $found->longitude);
		$this->assertSame('Old Town, North Province', $found->locationText);
		$this->assertSame('place', $found->category);
		$this->assertSame('planned', $found->status);
		$this->assertSame(4, $found->rating);
		$this->assertSame('https://example.org', $found->link);
		$this->assertSame('https://example.org/video', $found->sourceUrl);
		$this->assertSame(['a', 'b'], $found->tags);
		$this->assertNull($found->coverPhotoId);
	}

	public function testPlaceNullableColumnsAndUpdate(): void {
		$repo = Server::get(PlaceRepository::class);
		$place = $this->place($this->userId, 1);
		$place->description = null;
		$place->latitude = null;
		$place->longitude = null;
		$place->locationText = null;
		$place->rating = null;
		$place->link = null;
		$place->sourceUrl = null;
		$place->tags = [];
		$repo->insert($place);

		$found = $repo->findOwned($this->userId, $place->id);
		$this->assertNotNull($found);
		$this->assertNull($found->description);
		$this->assertNull($found->latitude);
		$this->assertNull($found->rating);
		$this->assertSame([], $found->tags);

		$found->name = 'Changed';
		$found->deleted = true;
		$found->version = 9;
		$repo->update($found);
		$again = $repo->findOwned($this->userId, $place->id);
		$this->assertSame('Changed', $again->name);
		$this->assertTrue($again->deleted);
		$this->assertSame(9, $again->version);
	}

	public function testFindOwnedIsScopedToUser(): void {
		$repo = Server::get(PlaceRepository::class);
		$place = $this->place($this->userId, 1);
		$repo->insert($place);

		$this->assertNull($repo->findOwned($this->otherUserId, $place->id));
		$this->assertNull($repo->findOwned($this->userId, $this->uuid()));
	}

	/** @param list<array{version: int, id: string}> $keys @return list<string> */
	private static function keyIds(array $keys): array {
		return array_column($keys, 'id');
	}

	public function testFindChangedKeys(): void {
		$repo = Server::get(PlaceRepository::class);
		$v1 = $this->place($this->userId, 1);
		$v3 = $this->place($this->userId, 3);
		$v5 = $this->place($this->userId, 5);
		$v4 = $this->place($this->userId, 4);
		$v4->deleted = true;
		$other = $this->place($this->otherUserId, 10);
		foreach ([$v5, $v1, $v4, $v3, $other] as $p) {
			$repo->insert($p);
		}

		$keys = $repo->findChangedKeys($this->userId, 2, null, 100, 10);
		$this->assertSame([['version' => 3, 'id' => $v3->id], ['version' => 4, 'id' => $v4->id], ['version' => 5, 'id' => $v5->id]], $keys, 'tombstones included, by version');
		$this->assertTrue($repo->findOwnedByIds($this->userId, self::keyIds($keys))[$v4->id]->deleted);

		$this->assertSame([$v3->id, $v4->id], self::keyIds($repo->findChangedKeys($this->userId, 2, null, 100, 2)));
		$this->assertSame([$v3->id, $v4->id], self::keyIds($repo->findChangedKeys($this->userId, 2, null, 4, 10)), 'bounded by upTo');
		$this->assertSame([$v4->id, $v5->id], self::keyIds($repo->findChangedKeys($this->userId, 3, $v3->id, 100, 10)), 'after (version, id)');
		$this->assertSame([], $repo->findChangedKeys($this->userId, 5, null, 100, 10));
		$this->assertSame([], $repo->findOwnedByIds($this->otherUserId, [$v3->id]));
	}

	public function testCollectionRoundTripAndChangedSince(): void {
		$repo = Server::get(CollectionRepository::class);
		$c = new Collection();
		$c->id = $this->uuid();
		$c->userId = $this->userId;
		$c->version = 4;
		$c->fieldVersions = ['name' => 3];
		$c->deleted = false;
		$c->createdAt = new \DateTimeImmutable('2026-01-02 03:04:05');
		$c->updatedAt = new \DateTimeImmutable('2026-01-02 03:04:05');
		$c->name = 'North';
		$c->description = null;
		$repo->insert($c);

		$found = $repo->findOwned($this->userId, $c->id);
		$this->assertNotNull($found);
		$this->assertSame('North', $found->name);
		$this->assertNull($found->description);
		$this->assertSame(['name' => 3], $found->fieldVersions);
		$this->assertNull($repo->findOwned($this->otherUserId, $c->id));
		$this->assertCount(1, $repo->findChangedKeys($this->userId, 3, null, 100, 10));
		$this->assertCount(0, $repo->findChangedKeys($this->userId, 4, null, 100, 10));
	}

	private function membership(string $placeId, string $collectionId, int $version = 1): Membership {
		$m = new Membership();
		$m->id = $this->uuid();
		$m->userId = $this->userId;
		$m->version = $version;
		$m->fieldVersions = [];
		$m->deleted = false;
		$m->createdAt = new \DateTimeImmutable('2026-01-02 03:04:05');
		$m->updatedAt = new \DateTimeImmutable('2026-01-02 03:04:05');
		$m->placeId = $placeId;
		$m->collectionId = $collectionId;
		return $m;
	}

	public function testMembershipRoundTripAndFinders(): void {
		$repo = Server::get(MembershipRepository::class);
		$p1 = $this->uuid();
		$p2 = $this->uuid();
		$c1 = $this->uuid();
		$m1 = $this->membership($p1, $c1, 3);
		$m2 = $this->membership($p2, $c1, 4);
		$repo->insert($m1);
		$repo->insert($m2);

		$found = $repo->findOwned($this->userId, $m1->id);
		$this->assertNotNull($found);
		$this->assertSame($p1, $found->placeId);
		$this->assertSame($c1, $found->collectionId);

		$this->assertCount(1, $repo->findByPlace($this->userId, $p1));
		$this->assertCount(0, $repo->findByPlace($this->otherUserId, $p1));
		$this->assertCount(2, $repo->findByCollection($this->userId, $c1));
		$pair = $repo->findLivePair($this->userId, $p2, $c1);
		$this->assertNotNull($pair);
		$this->assertSame($m2->id, $pair->id);
		$this->assertNull($repo->findLivePair($this->userId, $p2, $this->uuid()));
		$this->assertNull($repo->findLivePair($this->otherUserId, $p2, $c1));

		$this->assertSame([$m2->id], self::keyIds($repo->findChangedKeys($this->userId, 3, null, 100, 10)));
	}

	public function testMembershipPairIndexIsNotUnique(): void {
		// Uniqueness of live pairs is enforced by the entity writer, so that a pair can be
		// re-added after its membership was tombstoned.
		$repo = Server::get(MembershipRepository::class);
		$placeId = $this->uuid();
		$collectionId = $this->uuid();
		$repo->insert($this->membership($placeId, $collectionId));
		$repo->insert($this->membership($placeId, $collectionId));

		$this->assertNotNull($repo->findLivePair($this->userId, $placeId, $collectionId));
	}

	public function testPhotoRoundTripAndFinders(): void {
		$repo = Server::get(PhotoRepository::class);
		$placeId = $this->uuid();
		$make = function (int $position, int $version, ?int $fileId) use ($placeId): Photo {
			$p = new Photo();
			$p->id = $this->uuid();
			$p->userId = $this->userId;
			$p->version = $version;
			$p->fieldVersions = ['position' => 2];
			$p->deleted = false;
			$p->createdAt = new \DateTimeImmutable('2026-01-02 03:04:05');
			$p->updatedAt = new \DateTimeImmutable('2026-01-02 03:04:05');
			$p->placeId = $placeId;
			$p->position = $position;
			$p->caption = $fileId === null ? null : 'Plaza';
			$p->fileId = $fileId;
			$p->mime = $fileId === null ? null : 'image/jpeg';
			return $p;
		};
		$second = $make(2, 2, 12345678901);
		$first = $make(1, 7, null);
		$repo->insert($second);
		$repo->insert($first);

		$found = $repo->findOwned($this->userId, $second->id);
		$this->assertNotNull($found);
		$this->assertSame(2, $found->position);
		$this->assertSame('Plaza', $found->caption);
		$this->assertSame(12345678901, $found->fileId);
		$this->assertSame('image/jpeg', $found->mime);
		$this->assertSame(['position' => 2], $found->fieldVersions);

		$pending = $repo->findOwned($this->userId, $first->id);
		$this->assertNull($pending->fileId);
		$this->assertNull($pending->mime);
		$this->assertNull($pending->caption);

		$byPlace = $repo->findByPlace($this->userId, $placeId);
		$this->assertSame([$first->id, $second->id], array_map(static fn (Photo $p): string => $p->id, $byPlace));
		$this->assertSame([], $repo->findByPlace($this->otherUserId, $placeId));
		$this->assertSame([$first->id], self::keyIds($repo->findChangedKeys($this->userId, 2, null, 100, 10)));
	}

	public function testTravelCompositeKey(): void {
		$repo = Server::get(TravelRepository::class);
		$placeId = $this->uuid();
		$t = new Travel();
		$t->placeId = $placeId;
		$t->userId = $this->userId;
		$t->durationS = 3600;
		$t->distanceM = 120000;
		$t->status = 'ok';
		$t->version = 6;
		$repo->insert($t);

		$found = $repo->findOneBy(['placeId' => $placeId, 'userId' => $this->userId]);
		$this->assertSame(3600, $found->durationS);
		$this->assertSame(120000, $found->distanceM);
		$this->assertSame('ok', $found->status);
		$this->assertSame(6, $found->version);

		$found->status = 'pending';
		$found->durationS = null;
		$found->distanceM = null;
		$found->version = 7;
		$repo->update($found);
		$again = $repo->findOneBy(['placeId' => $placeId, 'userId' => $this->userId]);
		$this->assertSame('pending', $again->status);
		$this->assertNull($again->durationS);
		$this->assertSame(7, $again->version);
	}

	public function testUserStateGetOrCreate(): void {
		$repo = Server::get(UserStateRepository::class);
		$state = $repo->getOrCreate($this->userId);
		$this->assertSame($this->userId, $state->userId);
		$this->assertSame(0, $state->version);
		$this->assertSame(0, $state->purgedVersion);
		$this->assertNull($state->homeLat);
		$this->assertNull($state->homeLon);
		$this->assertNull($state->homeLabel);
		$this->assertSame('Tripbook', $state->photoFolder);
		$this->assertSame(0, $state->settingsVersion);

		$state->version = 12;
		$state->homeLat = 40.5;
		$state->homeLon = -3.5;
		$state->homeLabel = 'Casa';
		$repo->update($state);

		$again = $repo->getOrCreate($this->userId);
		$this->assertSame(12, $again->version);
		$this->assertSame(40.5, $again->homeLat);
		$this->assertSame('Casa', $again->homeLabel);

		$this->assertSame(0, $repo->getOrCreate($this->otherUserId)->version);
	}

	public function testSyncClient(): void {
		$repo = Server::get(SyncClientRepository::class);
		$this->assertNull($repo->find($this->clientId));

		$c = new SyncClient();
		$c->clientId = $this->clientId;
		$c->userId = $this->userId;
		$c->lastMutationId = 42;
		$c->lastSeen = new \DateTimeImmutable('2026-02-03 04:05:06');
		$repo->insert($c);

		$found = $repo->find($this->clientId);
		$this->assertNotNull($found);
		$this->assertSame($this->userId, $found->userId);
		$this->assertSame(42, $found->lastMutationId);
		$this->assertEquals($c->lastSeen, $found->lastSeen);
	}
}
