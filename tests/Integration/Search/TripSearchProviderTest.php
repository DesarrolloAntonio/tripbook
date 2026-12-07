<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Integration\Search;

use OCA\Tripbook\Search\TripSearchProvider;
use OCA\Tripbook\Sync\AfterCommit;
use OCA\Tripbook\Sync\EntityWriter;
use OCA\Tripbook\Sync\Mutation;
use OCA\Tripbook\Sync\Uuid;
use OCA\Tripbook\Tests\Integration\TripPhotoRows;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\IUser;
use OCP\IUserManager;
use OCP\Search\ISearchQuery;
use OCP\Search\SearchResult;
use OCP\Server;
use PHPUnit\Framework\TestCase;

final class TripSearchProviderTest extends TestCase {
	private const array TABLES = ['tripbook_trip_photos', 'tripbook_stops', 'tripbook_trip_shares', 'tripbook_trips', 'tripbook_users'];

	private IDBConnection $connection;
	private EntityWriter $writer;
	private TripSearchProvider $provider;
	private IUser $user;
	private IUser $otherUser;

	protected function setUp(): void {
		$this->connection = Server::get(IDBConnection::class);
		$this->writer = Server::get(EntityWriter::class);
		$this->provider = Server::get(TripSearchProvider::class);
		$suffix = bin2hex(random_bytes(6));
		$users = Server::get(IUserManager::class);
		$this->user = $users->createUser('trip-search-' . $suffix, 'Pw-' . bin2hex(random_bytes(16))) ?: self::fail('user not created');
		$this->otherUser = $users->createUser('trip-search-other-' . $suffix, 'Pw-' . bin2hex(random_bytes(16))) ?: self::fail('user not created');
	}

	protected function tearDown(): void {
		while ($this->connection->inTransaction()) {
			$this->connection->rollBack();
		}
		Server::get(AfterCommit::class)->discardSince(0);
		$uids = [$this->user->getUID(), $this->otherUser->getUID()];
		foreach (self::TABLES as $table) {
			$qb = $this->connection->getQueryBuilder();
			$qb->delete($table)
				->where($qb->expr()->in('user_id', $qb->createNamedParameter($uids, IQueryBuilder::PARAM_STR_ARRAY)))
				->executeStatement();
		}
		foreach ([$this->user, $this->otherUser] as $user) {
			$user->delete();
		}
	}

	/** @param array<string, mixed> $fields */
	private function trip(string $name, array $fields = [], ?IUser $user = null): string {
		$id = Uuid::v7();
		$result = $this->writer->apply(($user ?? $this->user)->getUID(), new Mutation('trip', $id, 'upsert', null, ['name' => $name, ...$fields]));
		$this->assertSame('applied', $result->status, json_encode($result->server) ?: '');
		return $id;
	}

	private function stop(string $tripId, string $name, ?IUser $user = null): string {
		$id = Uuid::v7();
		$result = $this->writer->apply(($user ?? $this->user)->getUID(), new Mutation('stop', $id, 'upsert', null, ['tripId' => $tripId, 'name' => $name]));
		$this->assertSame('applied', $result->status, json_encode($result->server) ?: '');
		return $id;
	}

	private function search(string $term, int $limit = 5, int|string|null $cursor = null, ?IUser $user = null): SearchResult {
		$query = $this->createStub(ISearchQuery::class);
		$query->method('getTerm')->willReturn($term);
		$query->method('getLimit')->willReturn($limit);
		$query->method('getCursor')->willReturn($cursor);
		return $this->provider->search($user ?? $this->user, $query);
	}

	/** @return array{entries: list<array<string, mixed>>, isPaginated: bool, cursor: int|string|null} */
	private function serialize(SearchResult $result): array {
		/** @var array{entries: list<array<string, mixed>>, isPaginated: bool, cursor: int|string|null} */
		return json_decode(json_encode($result, JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);
	}

	public function testFindsByNameNotesAndStopNameAndIsolatesUsers(): void {
		$iceland = $this->trip('Ísland Ring Road', ['startDate' => '2026-08-12', 'endDate' => '2026-08-19']);
		$photoId = TripPhotoRows::insert($this->user->getUID(), $iceland, 42, '2026-08-12T10:00:00', 64.3, -20.1);
		$alps = $this->trip('Alps Plan', ['notes' => 'Scenic mountain pass']);
		$this->stop($alps, 'Salzburg');
		$this->trip('Secret Alps', [], $this->otherUser);

		$byAccent = $this->serialize($this->search('island'));
		$this->assertCount(1, $byAccent['entries']);
		$this->assertSame('Ísland Ring Road', $byAccent['entries'][0]['title']);
		$this->assertStringContainsString('/apps/tripbook/trip/' . $iceland, (string)$byAccent['entries'][0]['resourceUrl']);
		$this->assertStringContainsString('/trip-photos/' . $photoId . '/preview', (string)$byAccent['entries'][0]['thumbnailUrl']);
		$this->assertStringContainsString('2026-08-12 – 2026-08-19', (string)$byAccent['entries'][0]['subline']);

		$byStop = $this->serialize($this->search('salzburg'));
		$this->assertSame(['Alps Plan'], array_column($byStop['entries'], 'title'));

		$byNotes = $this->serialize($this->search('mountain'));
		$this->assertSame(['Alps Plan'], array_column($byNotes['entries'], 'title'));

		$isolated = $this->serialize($this->search('alps'));
		$this->assertSame(['Alps Plan'], array_column($isolated['entries'], 'title'));
	}

	public function testPaginatesMatchingTrips(): void {
		$this->trip('Road Trip 1');
		$this->trip('Road Trip 2');
		$this->trip('Road Trip 3');

		$first = $this->serialize($this->search('road', limit: 2));
		$this->assertTrue($first['isPaginated']);
		$this->assertCount(2, $first['entries']);
		$this->assertSame(2, $first['cursor']);

		$second = $this->serialize($this->search('road', limit: 2, cursor: $first['cursor']));
		$this->assertFalse($second['isPaginated']);
		$this->assertCount(1, $second['entries']);
	}
}
