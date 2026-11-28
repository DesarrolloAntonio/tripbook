<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Integration\Search;

use OCA\Tripbook\Db\PhotoRepository;
use OCA\Tripbook\Search\PlaceSearchProvider;
use OCA\Tripbook\Sync\AfterCommit;
use OCA\Tripbook\Sync\EntityWriter;
use OCA\Tripbook\Sync\Mutation;
use OCA\Tripbook\Sync\Validator\PlaceValidator;
use OCA\Tripbook\Sync\VersionClock;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\IUser;
use OCP\IUserManager;
use OCP\Search\ISearchQuery;
use OCP\Search\SearchResult;
use OCP\Server;
use PHPUnit\Framework\TestCase;

final class PlaceSearchProviderTest extends TestCase {
	private const array TABLES = ['tripbook_memberships', 'tripbook_collections', 'tripbook_photos', 'tripbook_places', 'tripbook_travel', 'tripbook_users'];
	private const int PAGE_SIZE = 2;

	private IDBConnection $connection;
	private EntityWriter $writer;
	private PlaceSearchProvider $provider;
	private IUser $user;
	private IUser $otherUser;

	protected function setUp(): void {
		$this->connection = Server::get(IDBConnection::class);
		$this->writer = Server::get(EntityWriter::class);
		$this->provider = Server::get(PlaceSearchProvider::class);
		$suffix = bin2hex(random_bytes(6));
		$users = Server::get(IUserManager::class);
		$this->user = $users->createUser('search-' . $suffix, 'Pw-' . bin2hex(random_bytes(16))) ?: self::fail('user not created');
		$this->otherUser = $users->createUser('search-other-' . $suffix, 'Pw-' . bin2hex(random_bytes(16))) ?: self::fail('user not created');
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

	private function uuid(): string {
		$hex = bin2hex(random_bytes(16));
		$hex[12] = '7';
		$hex[16] = dechex(8 | (hexdec($hex[16]) & 3));
		return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' . substr($hex, 12, 4) . '-' . substr($hex, 16, 4) . '-' . substr($hex, 20);
	}

	/** @param array<string, mixed> $fields */
	private function upsert(string $type, string $id, array $fields, ?IUser $user = null): void {
		$result = $this->writer->apply(($user ?? $this->user)->getUID(), new Mutation($type, $id, 'upsert', null, $fields));
		$this->assertSame('applied', $result->status, json_encode($result->server) ?: '');
	}

	/** @param array<string, mixed> $fields */
	private function place(string $name, array $fields = [], ?IUser $user = null): string {
		$id = $this->uuid();
		$this->upsert('place', $id, ['name' => $name, ...$fields], $user);
		return $id;
	}

	private function search(string $term, int $limit = 5, int|string|null $cursor = null, ?IUser $user = null): SearchResult {
		$query = $this->createStub(ISearchQuery::class);
		$query->method('getTerm')->willReturn($term);
		$query->method('getLimit')->willReturn($limit);
		$query->method('getCursor')->willReturn($cursor);
		return $this->provider->search($user ?? $this->user, $query);
	}

	/** @return list<string> */
	private function titles(SearchResult $result): array {
		return array_column($this->serialize($result)['entries'], 'title');
	}

	/** @return array{entries: list<array<string, mixed>>, isPaginated: bool, cursor: int|string|null} */
	private function serialize(SearchResult $result): array {
		// As the unified search endpoint sends it: entries are serialized objects.
		/** @var array{entries: list<array<string, mixed>>, isPaginated: bool, cursor: int|string|null} */
		return json_decode(json_encode($result, JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);
	}

	public function testFindsByNameLocationAndDescriptionIgnoringCase(): void {
		$this->place('Casa Rural Sol');
		$this->place('Otro', ['locationText' => 'Cerca del SOL naciente']);
		$this->place('Tercero', ['description' => 'Sol y playa']);
		$this->place('Luna');

		$this->assertSame(['Casa Rural Sol', 'Otro', 'Tercero'], $this->titles($this->search('sol')));
	}

	public function testOtherUsersPlacesNeverAppear(): void {
		$this->place('Mine');
		$this->place('Mine of someone else', [], $this->otherUser);

		$this->assertSame(['Mine'], $this->titles($this->search('mine')));
		$this->assertSame(['Mine of someone else'], $this->titles($this->search('mine', user: $this->otherUser)));
	}

	public function testWildcardsAndAccentsAreLiteral(): void {
		$this->place('Cien por cien');
		$this->place('100% natural');
		$this->place('a_b');
		$this->place('axb');
		$this->place('Málaga');

		$this->assertSame(['100% natural'], $this->titles($this->search('%')));
		$this->assertSame(['a_b'], $this->titles($this->search('a_b')));
		$this->assertSame(['Málaga'], $this->titles($this->search('málaga')));
		// Not asserted: 'MÁLAGA' finds 'Málaga' on PostgreSQL and MySQL but not necessarily on SQLite,
		// whose case folding covers ASCII only.
	}

	public function testBlankTermFindsNothing(): void {
		$this->place('Anything');

		$this->assertSame([], $this->titles($this->search('  ')));
	}

	public function testDeletedPlacesAreExcluded(): void {
		$deleted = $this->place('Gone town');
		$this->place('Kept town');
		$this->writer->apply($this->user->getUID(), new Mutation('place', $deleted, 'delete', null, []));

		$this->assertSame(['Kept town'], $this->titles($this->search('town')));
	}

	public function testCursorWalksAllPlacesExactlyOnce(): void {
		foreach (['Villa A', 'Villa B', 'Villa C', 'Villa D', 'Villa E', 'Other'] as $name) {
			$this->place($name);
		}

		$seen = [];
		$cursor = null;
		$pages = 0;
		do {
			$page = $this->serialize($this->search('villa', self::PAGE_SIZE, $cursor));
			array_push($seen, ...array_column($page['entries'], 'title'));
			$cursor = $page['isPaginated'] ? $page['cursor'] : null;
			$pages++;
		} while ($cursor !== null && $pages < 10);

		$this->assertSame(['Villa A', 'Villa B', 'Villa C', 'Villa D', 'Villa E'], $seen);
		$this->assertSame(3, $pages);
	}

	public function testExactlyFullLastPageIsComplete(): void {
		$this->place('Villa A');
		$this->place('Villa B');

		$page = $this->serialize($this->search('villa', self::PAGE_SIZE));

		$this->assertFalse($page['isPaginated']);
	}

	public function testEntryFields(): void {
		$placeId = $this->place('Hotel Sol', ['locationText' => 'Segovia', 'category' => 'hotel']);
		$this->place('Sin sitio', ['category' => 'route']);

		$entries = $this->serialize($this->search('sol'))['entries'];

		$this->assertCount(1, $entries);
		$this->assertSame('Hotel Sol', $entries[0]['title']);
		$this->assertSame('Segovia · Hotel', $entries[0]['subline']);
		$this->assertStringEndsWith('/apps/tripbook/place/' . $placeId, (string)$entries[0]['resourceUrl']);
		$this->assertStringStartsWith('http', (string)$entries[0]['resourceUrl']);
		$this->assertSame('', $entries[0]['thumbnailUrl']);
		$this->assertFalse($entries[0]['rounded']);
		$this->assertSame('Route', $this->serialize($this->search('sin sitio'))['entries'][0]['subline']);
	}

	public function testEveryCategoryHasALabel(): void {
		foreach (PlaceValidator::CATEGORIES as $category) {
			$this->place('Labelled ' . $category, ['category' => $category]);
		}

		$entries = $this->serialize($this->search('labelled', 10))['entries'];
		$this->assertCount(count(PlaceValidator::CATEGORIES), $entries);
		foreach ($entries as $entry) {
			$this->assertNotSame('', $entry['subline'], $entry['title'] . ' has no category label');
		}
	}

	public function testALimitOfZeroStillAdvances(): void {
		$this->place('Villa A');
		$this->place('Villa B');

		$page = $this->serialize($this->search('villa', 0));

		$this->assertSame(['Villa A'], array_column($page['entries'], 'title'));
		$this->assertSame(1, $page['cursor']);
	}

	public function testThumbnailIsTheCoverPreview(): void {
		$placeId = $this->place('Con foto');
		$photoId = $this->uuid();
		$this->upsert('photo', $photoId, ['placeId' => $placeId]);
		$seen = Server::get(VersionClock::class)->current($this->user->getUID());
		$this->writer->apply($this->user->getUID(), new Mutation('place', $placeId, 'upsert', $seen, ['name' => 'Con foto', 'coverPhotoId' => $photoId]));
		$noContent = $this->serialize($this->search('con foto'))['entries'][0];
		$this->assertSame('', $noContent['thumbnailUrl'], 'a photo without content has no preview');

		$photos = Server::get(PhotoRepository::class);
		$photo = $photos->findOwned($this->user->getUID(), $photoId) ?? self::fail('photo missing');
		$photo->fileId = 1;
		$photos->update($photo);

		$entry = $this->serialize($this->search('con foto'))['entries'][0];
		$this->assertStringContainsString('/photos/' . $photoId . '/preview', (string)$entry['thumbnailUrl']);
	}

	public function testOrderIsFirstInsideTheApp(): void {
		$this->assertSame(-1, $this->provider->getOrder('tripbook.page.index', []));
		$this->assertGreaterThan(0, $this->provider->getOrder('files.view.index', []));
	}
}
