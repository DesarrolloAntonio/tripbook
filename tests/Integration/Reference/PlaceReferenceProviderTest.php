<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Integration\Reference;

use OCA\Tripbook\Db\PhotoRepository;
use OCA\Tripbook\Db\PlaceRepository;
use OCA\Tripbook\Db\Travel;
use OCA\Tripbook\Db\TravelRepository;
use OCA\Tripbook\Db\UserStateRepository;
use OCA\Tripbook\Http\OsrmClient;
use OCA\Tripbook\Reference\PlaceReferenceProvider;
use OCA\Tripbook\Reference\PlaceReferences;
use OCA\Tripbook\Service\PlaceLinks;
use OCA\Tripbook\Service\PlaceReferenceCache;
use OCA\Tripbook\Service\SettingsService;
use OCA\Tripbook\Service\Sleeper;
use OCA\Tripbook\Service\TravelQueue;
use OCA\Tripbook\Service\TravelService;
use OCA\Tripbook\Sync\AfterCommit;
use OCA\Tripbook\Sync\EntityWriter;
use OCA\Tripbook\Sync\Mutation;
use OCA\Tripbook\Sync\Uuid;
use OCA\Tripbook\Sync\VersionClock;
use OCP\Collaboration\Reference\IReference;
use OCP\Collaboration\Reference\IReferenceManager;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use OCP\Server;
use PHPUnit\Framework\TestCase;

final class PlaceReferenceProviderTest extends TestCase {
	private const array TABLES = ['tripbook_memberships', 'tripbook_collections', 'tripbook_categories', 'tripbook_photos', 'tripbook_places', 'tripbook_travel', 'tripbook_users'];
	private const int ONE_HOUR_TWENTY = 4800;

	private IDBConnection $connection;
	private EntityWriter $writer;
	private IUserSession $session;
	private PlaceReferenceProvider $provider;
	private IUser $user;
	private IUser $otherUser;

	protected function setUp(): void {
		$this->connection = Server::get(IDBConnection::class);
		$this->writer = Server::get(EntityWriter::class);
		$this->session = Server::get(IUserSession::class);
		$this->provider = Server::get(PlaceReferenceProvider::class);
		$suffix = bin2hex(random_bytes(6));
		$users = Server::get(IUserManager::class);
		$this->user = $users->createUser('ref-' . $suffix, 'Pw-' . bin2hex(random_bytes(16))) ?: self::fail('user not created');
		$this->otherUser = $users->createUser('ref-other-' . $suffix, 'Pw-' . bin2hex(random_bytes(16))) ?: self::fail('user not created');
		$this->session->setUser($this->user);
	}

	protected function tearDown(): void {
		$this->session->setUser(null);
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
	private function place(string $name, array $fields = [], ?IUser $user = null): string {
		$id = Uuid::v7();
		$result = $this->writer->apply(($user ?? $this->user)->getUID(), new Mutation('place', $id, 'upsert', null, ['name' => $name, ...$fields]));
		$this->assertSame('applied', $result->status, json_encode($result->server) ?: '');
		return $id;
	}

	private function link(string $placeId, string $path = '/apps/tripbook/place/'): string {
		return Server::get(IURLGenerator::class)->getAbsoluteURL($path . $placeId);
	}

	private function canonicalLink(string $placeId): string {
		return Server::get(PlaceLinks::class)->place($placeId);
	}

	private function resolve(string $text): IReference {
		return $this->provider->resolveReference($text) ?? self::fail('no preview for ' . $text);
	}

	public function testMatchesLinksToAPlaceOfThisInstanceOnly(): void {
		$id = Uuid::v7();

		$this->assertTrue($this->provider->matchReference($this->link($id)));
		$this->assertTrue($this->provider->matchReference($this->link($id, '/apps/tripbook/map/place/')));
		$this->assertTrue($this->provider->matchReference($this->link($id, '/index.php/apps/tripbook/place/')));
		$this->assertFalse($this->provider->matchReference($this->link('new')));
		$this->assertFalse($this->provider->matchReference('https://elsewhere.example.com/apps/tripbook/place/' . $id));
	}

	public function testRichObjectCarriesThePlaceAndItsDriveTime(): void {
		$id = $this->place('Hotel Sol', ['locationText' => 'Segovia', 'category' => 'hotel', 'status' => 'visited', 'rating' => 4]);
		$travel = new Travel();
		$travel->placeId = $id;
		$travel->userId = $this->user->getUID();
		$travel->durationS = self::ONE_HOUR_TWENTY;
		$travel->distanceM = 100_000;
		$travel->status = Travel::OK;
		Server::get(TravelRepository::class)->insert($travel);

		$reference = $this->resolve($this->link($id));

		$this->assertSame(PlaceReferences::RICH_OBJECT_TYPE, $reference->getRichObjectType());
		$this->assertSame([
			'name' => 'Hotel Sol',
			'locationText' => 'Segovia',
			'category' => 'hotel',
			'customCategory' => null,
			'rating' => 4,
			'coverUrl' => null,
			'driveTime' => '1 h 20 min',
			'url' => $this->canonicalLink($id),
		], $reference->getRichObject());
	}

	public function testPlainFieldsServeClientsWithoutTheWidget(): void {
		$id = $this->place('Hotel Sol', ['locationText' => 'Segovia', 'category' => 'hotel']);

		$reference = $this->resolve($this->link($id, '/apps/tripbook/map/place/'));

		$this->assertSame('Hotel Sol', $reference->getTitle());
		$this->assertSame('Segovia · Hotel', $reference->getDescription());
		$this->assertSame($this->canonicalLink($id), $reference->getUrl(), 'the canonical link, whichever form was pasted');
		$this->assertNull($reference->getImageUrl());
		$this->assertTrue($reference->getAccessible());
	}

	private function category(string $name, string $icon, string $color): string {
		$id = Uuid::v7();
		$result = $this->writer->apply($this->user->getUID(), new Mutation('category', $id, 'upsert', null, ['name' => $name, 'icon' => $icon, 'color' => $color]));
		$this->assertSame('applied', $result->status, json_encode($result->server) ?: '');
		return $id;
	}

	public function testCustomCategoryIsNamedAndDrawnInThePreview(): void {
		$category = $this->category('Restaurants', 'silverware-fork-knife', 'red');
		$id = $this->place('Casa Lucio', ['locationText' => 'Madrid', 'category' => $category]);

		$reference = $this->resolve($this->link($id));

		$this->assertSame('Madrid · Restaurants', $reference->getDescription());
		$this->assertSame($category, $reference->getRichObject()['category']);
		$this->assertSame(['name' => 'Restaurants', 'icon' => 'silverware-fork-knife', 'color' => 'red'], $reference->getRichObject()['customCategory']);
	}

	public function testCategoryChangesShowInTheCachedPreview(): void {
		$userId = $this->user->getUID();
		$category = $this->category('Restaurants', 'silverware-fork-knife', 'red');
		$link = $this->link($this->place('Casa Lucio', ['category' => $category]));
		$this->assertSame('Restaurants', $this->resolveCached($link)?->getDescription());

		$this->writer->apply($userId, new Mutation('category', $category, 'upsert', Server::get(VersionClock::class)->current($userId), ['name' => 'Taverns']));
		$this->assertSame('Taverns', $this->resolveCached($link)?->getDescription());

		$this->writer->apply($userId, new Mutation('category', $category, 'delete', null, []));
		$this->assertSame('General', $this->resolveCached($link)?->getDescription());
		$this->assertNull($this->resolveCached($link)?->getRichObject()['customCategory']);
	}

	public function testPlaceWithoutOptionalFields(): void {
		$id = $this->place('Bare');

		$richObject = $this->resolve($this->link($id))->getRichObject();

		$this->assertNull($richObject['locationText']);
		$this->assertNull($richObject['rating']);
		$this->assertNull($richObject['driveTime']);
		$this->assertSame('General', $this->resolve($this->link($id))->getDescription(), 'no dangling separators');
	}

	public function testUnfinishedTravelShowsNoDriveTime(): void {
		$id = $this->place('Pending');
		$travel = new Travel();
		$travel->placeId = $id;
		$travel->userId = $this->user->getUID();
		$travel->status = Travel::PENDING;
		Server::get(TravelRepository::class)->insert($travel);

		$this->assertNull($this->resolve($this->link($id))->getRichObject()['driveTime']);
	}

	public function testCoverPreviewIsTheImageAndTheCoverUrl(): void {
		$placeId = $this->place('Con foto');
		$photoId = Uuid::v7();
		$this->writer->apply($this->user->getUID(), new Mutation('photo', $photoId, 'upsert', null, ['placeId' => $placeId]));
		$seen = Server::get(VersionClock::class)->current($this->user->getUID());
		$this->writer->apply($this->user->getUID(), new Mutation('place', $placeId, 'upsert', $seen, ['name' => 'Con foto', 'coverPhotoId' => $photoId]));
		$photos = Server::get(PhotoRepository::class);
		$photo = $photos->findOwned($this->user->getUID(), $photoId) ?? self::fail('photo missing');
		$photo->fileId = 1;
		$photos->update($photo);

		$reference = $this->resolve($this->link($placeId));

		$this->assertStringContainsString('/photos/' . $photoId . '/preview', (string)$reference->getImageUrl());
		$this->assertSame($reference->getImageUrl(), $reference->getRichObject()['coverUrl']);
	}

	public function testForeignDeletedUnknownAndMalformedPlacesResolveToNothing(): void {
		$foreign = $this->place('Someone elses', [], $this->otherUser);
		$deleted = $this->place('Gone');
		$this->writer->apply($this->user->getUID(), new Mutation('place', $deleted, 'delete', null, []));

		$this->assertNull($this->provider->resolveReference($this->link($foreign)));
		$this->assertNull($this->provider->resolveReference($this->link($deleted)));
		$this->assertNull($this->provider->resolveReference($this->link(Uuid::v7())));
		$this->assertNull($this->provider->resolveReference($this->link('new')));
		$this->assertNull($this->provider->resolveReference($this->link('not-an-id')));
		$this->assertNull($this->provider->resolveReference('just some text'));
	}

	/** What the pages of Nextcloud get: the manager caches a preview for an hour. */
	private function resolveCached(string $link): ?IReference {
		return Server::get(IReferenceManager::class)->resolveReference($link);
	}

	public function testRenameShowsInTheCachedPreview(): void {
		$id = $this->place('Old name');
		$link = $this->link($id);
		$this->assertSame('Old name', $this->resolveCached($link)?->getTitle());

		$this->writer->apply($this->user->getUID(), new Mutation('place', $id, 'upsert', Server::get(VersionClock::class)->current($this->user->getUID()), ['name' => 'New name']));

		$this->assertSame('New name', $this->resolveCached($link)?->getTitle());
	}

	public function testDeletedPlaceLeavesTheCachedPreview(): void {
		$id = $this->place('Soon gone');
		$link = $this->link($id);
		$this->assertSame(PlaceReferences::RICH_OBJECT_TYPE, $this->resolveCached($link)?->getRichObjectType());

		$this->writer->apply($this->user->getUID(), new Mutation('place', $id, 'delete', null, []));

		$this->assertNotSame(PlaceReferences::RICH_OBJECT_TYPE, $this->resolveCached($link)?->getRichObjectType());
	}

	public function testDriveTimeShowsInTheCachedPreviewOnceCalculated(): void {
		$userId = $this->user->getUID();
		Server::get(SettingsService::class)->update($userId, ['home' => ['lat' => 40.0, 'lon' => -3.0, 'label' => null]]);
		$id = $this->place('Far away', ['latitude' => 41.0, 'longitude' => -4.0]);
		$link = $this->link($id);
		$this->assertNull($this->resolveCached($link)?->getRichObject()['driveTime']);
		$osrm = $this->createStub(OsrmClient::class);
		$osrm->method('route')->willReturn(['durationS' => 3600, 'distanceM' => 90000]);
		$service = new TravelService($this->connection, Server::get(VersionClock::class), Server::get(TravelRepository::class), Server::get(PlaceRepository::class), Server::get(UserStateRepository::class), $osrm, $this->createStub(Sleeper::class), Server::get(TravelQueue::class), Server::get(PlaceReferenceCache::class));

		$service->refresh($userId, $id);

		$this->assertSame('1 h', $this->resolveCached($link)?->getRichObject()['driveTime']);
	}

	public function testNothingResolvesWithoutAUser(): void {
		$id = $this->place('Mine');
		$this->session->setUser(null);

		$this->assertNull($this->provider->resolveReference($this->link($id)));
	}

	public function testCacheIsPerPlaceAndPerUser(): void {
		$id = $this->place('Mine');
		$link = $this->link($id);

		$this->assertSame($id, $this->provider->getCachePrefix($link));
		$this->assertSame($id, $this->provider->getCachePrefix($this->link($id, '/apps/tripbook/map/place/')));
		$this->assertSame($this->user->getUID(), $this->provider->getCacheKey($link));
		$this->session->setUser($this->otherUser);
		$this->assertSame($this->otherUser->getUID(), $this->provider->getCacheKey($link));
	}

	public function testDiscoverableAndSearchableThroughTheUnifiedSearch(): void {
		$this->assertSame('tripbook-place', $this->provider->getId());
		$this->assertSame('Tripbook places', $this->provider->getTitle());
		$this->assertSame(['tripbook'], $this->provider->getSupportedSearchProviderIds());
		$this->assertStringEndsWith('app-dark.svg', $this->provider->getIconUrl());
		$this->assertSame(['tripbook'], $this->provider->jsonSerialize()['search_providers_ids']);
	}
}
