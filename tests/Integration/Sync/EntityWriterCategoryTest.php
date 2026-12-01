<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Integration\Sync;

use OCA\Tripbook\Db\PlaceRepository;
use OCA\Tripbook\Sync\ApplyResult;
use OCA\Tripbook\Sync\EntityWriter;
use OCA\Tripbook\Sync\Mutation;
use OCA\Tripbook\Sync\Uuid;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\Server;
use PHPUnit\Framework\TestCase;

final class EntityWriterCategoryTest extends TestCase {
	private IDBConnection $connection;
	private EntityWriter $writer;
	private PlaceRepository $places;
	private string $userId;
	private string $otherUserId;

	protected function setUp(): void {
		$this->connection = Server::get(IDBConnection::class);
		$this->writer = Server::get(EntityWriter::class);
		$this->places = Server::get(PlaceRepository::class);
		$suffix = bin2hex(random_bytes(6));
		$this->userId = 'ewcat-' . $suffix;
		$this->otherUserId = 'ewcat-other-' . $suffix;
	}

	protected function tearDown(): void {
		while ($this->connection->inTransaction()) {
			$this->connection->rollBack();
		}
		foreach (['tripbook_categories', 'tripbook_places', 'tripbook_travel', 'tripbook_users'] as $table) {
			$qb = $this->connection->getQueryBuilder();
			$qb->delete($table)
				->where($qb->expr()->in('user_id', $qb->createNamedParameter([$this->userId, $this->otherUserId], IQueryBuilder::PARAM_STR_ARRAY)))
				->executeStatement();
		}
	}

	/** @param array<string, mixed> $fields */
	private function upsert(string $type, string $id, array $fields, ?string $userId = null, ?int $baseVersion = null): ApplyResult {
		return $this->writer->apply($userId ?? $this->userId, new Mutation($type, $id, Mutation::UPSERT, $baseVersion, $fields));
	}

	private function delete(string $type, string $id, ?string $userId = null): ApplyResult {
		return $this->writer->apply($userId ?? $this->userId, new Mutation($type, $id, Mutation::DELETE, null, []));
	}

	private function category(?string $userId = null): string {
		$id = Uuid::v7();
		$this->assertSame(ApplyResult::APPLIED, $this->upsert('category', $id, ['name' => 'Restaurants'], $userId)->status);
		return $id;
	}

	private function place(string $category): string {
		$id = Uuid::v7();
		$this->assertSame(ApplyResult::APPLIED, $this->upsert('place', $id, ['name' => 'P', 'category' => $category])->status);
		return $id;
	}

	public function testCategoryIsCreatedWithDefaultsAndUpdated(): void {
		$id = Uuid::v7();
		$this->assertSame(ApplyResult::REASON_VALIDATION, $this->upsert('category', $id, [])->reason);

		$created = $this->upsert('category', $id, ['name' => ' Restaurants ']);
		$this->assertSame(ApplyResult::APPLIED, $created->status);
		$this->assertSame(['name' => 'Restaurants', 'icon' => 'map-marker', 'color' => 'blue'], array_intersect_key($created->server ?? [], ['name' => true, 'icon' => true, 'color' => true]));

		$updated = $this->upsert('category', $id, ['icon' => 'silverware-fork-knife', 'color' => 'red'], baseVersion: $created->version);
		$this->assertSame(ApplyResult::APPLIED, $updated->status);
		$this->assertSame('silverware-fork-knife', $updated->server['icon'] ?? null);
		$this->assertSame('red', $updated->server['color'] ?? null);
	}

	public function testAnotherUsersCategoryIsUnknown(): void {
		$id = $this->category($this->otherUserId);

		$this->assertSame(ApplyResult::REASON_NOT_FOUND, $this->upsert('category', $id, ['name' => 'Mine'])->reason);
		$this->assertSame(ApplyResult::REASON_NOT_FOUND, $this->delete('category', $id)->reason);
	}

	public function testPlaceTakesBuiltInOrOwnLiveCategory(): void {
		$own = $this->category();
		$foreign = $this->category($this->otherUserId);
		$deleted = $this->category();
		$this->delete('category', $deleted);

		$this->assertSame($own, $this->places->findOwned($this->userId, $this->place($own))?->category);
		$this->assertSame('hotel', $this->places->findOwned($this->userId, $this->place('hotel'))?->category);
		foreach ([$foreign, $deleted, Uuid::v7()] as $category) {
			$result = $this->upsert('place', Uuid::v7(), ['name' => 'P', 'category' => $category]);
			$this->assertSame(ApplyResult::REASON_VALIDATION, $result->reason);
			$this->assertArrayHasKey('category', $result->server['errors'] ?? []);
		}
	}

	public function testDeletingCategoryMovesItsPlacesToGeneralWithTheSameVersion(): void {
		$category = $this->category();
		$moved = [$this->place($category), $this->place($category)];
		$untouched = $this->place('hotel');
		$untouchedVersion = $this->places->findOwned($this->userId, $untouched)?->version;

		$result = $this->delete('category', $category);

		$this->assertSame(ApplyResult::APPLIED, $result->status);
		$this->assertTrue($result->server['deleted'] ?? null);
		foreach ($moved as $id) {
			$place = $this->places->findOwned($this->userId, $id);
			$this->assertSame('general', $place?->category);
			$this->assertSame($result->version, $place->version);
			// A field change: an edit of the category based on an older version conflicts.
			$this->assertSame($result->version, $place->fieldVersions['category'] ?? null);
		}
		$this->assertSame($untouchedVersion, $this->places->findOwned($this->userId, $untouched)?->version);
	}

	public function testKeepingTheCategoryOfAPlaceNeedsNoCheck(): void {
		$category = $this->category();
		$place = $this->place($category);
		$version = $this->places->findOwned($this->userId, $place)?->version;

		$result = $this->upsert('place', $place, ['name' => 'Renamed', 'category' => $category], baseVersion: $version);

		$this->assertSame(ApplyResult::APPLIED, $result->status);
	}
}
