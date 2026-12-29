<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Integration\Sync;

use OC\AppFramework\ORM\EntityManager;
use OCA\Tripbook\Db\Photo;
use OCA\Tripbook\Db\PhotoRepository;
use OCA\Tripbook\Db\PlaceRepository;
use OCA\Tripbook\Db\Travel;
use OCA\Tripbook\Db\TravelRepository;
use OCA\Tripbook\Db\UserStateRepository;
use OCA\Tripbook\Sync\ApplyResult;
use OCA\Tripbook\Sync\EntityWriter;
use OCA\Tripbook\Sync\Mutation;
use OCA\Tripbook\Sync\PullService;
use OCA\Tripbook\Sync\Uuid;
use OCA\Tripbook\Sync\VersionClock;
use OCA\Tripbook\Tests\Integration\CollectionRows;
use OCA\Tripbook\Tests\Integration\TripPhotoRows;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\Server;
use PHPUnit\Framework\TestCase;

final class PullServiceTest extends TestCase {
	private const array TABLES = ['tripbook_memberships', 'tripbook_collections', 'tripbook_categories', 'tripbook_trips', 'tripbook_trip_checklists', 'tripbook_checklist_templates', 'tripbook_trip_bookings', 'tripbook_trip_expenses', 'tripbook_trip_photos', 'tripbook_stops', 'tripbook_photos', 'tripbook_places', 'tripbook_travel', 'tripbook_users'];

	private IDBConnection $connection;
	private EntityWriter $writer;
	private PullService $pull;
	private VersionClock $clock;
	private string $userId;
	private string $otherUserId;

	protected function setUp(): void {
		$this->connection = Server::get(IDBConnection::class);
		$this->writer = Server::get(EntityWriter::class);
		$this->pull = Server::get(PullService::class);
		$this->clock = Server::get(VersionClock::class);
		$suffix = bin2hex(random_bytes(6));
		$this->userId = 'pull-' . $suffix;
		$this->otherUserId = 'pull-other-' . $suffix;
	}

	protected function tearDown(): void {
		while ($this->connection->inTransaction()) {
			$this->connection->rollBack();
		}
		foreach (self::TABLES as $table) {
			$qb = $this->connection->getQueryBuilder();
			$qb->delete($table)
				->where($qb->expr()->in('user_id', $qb->createNamedParameter([$this->userId, $this->otherUserId], IQueryBuilder::PARAM_STR_ARRAY)))
				->executeStatement();
		}
	}

	/** @param array<string, mixed> $fields */
	private function upsert(string $type, array $fields, ?string $id = null, ?string $userId = null): string {
		$id ??= Uuid::v7();
		$result = $this->writer->apply($userId ?? $this->userId, new Mutation($type, $id, 'upsert', null, $fields));
		$this->assertSame(ApplyResult::APPLIED, $result->status, json_encode($result->server) ?: '');
		return $id;
	}

	/** Update as a client that saw the latest version (so it is not a conflict). */
	private function rename(string $id, string $name): void {
		$result = $this->writer->apply($this->userId, new Mutation('place', $id, 'upsert', $this->clock->current($this->userId), ['name' => $name]));
		$this->assertSame(ApplyResult::APPLIED, $result->status);
	}

	private function delete(string $type, string $id): int {
		$result = $this->writer->apply($this->userId, new Mutation($type, $id, 'delete', null, []));
		$this->assertSame(ApplyResult::APPLIED, $result->status);
		$this->assertNotNull($result->version);
		return $result->version;
	}

	private function place(string $name = 'P', ?string $userId = null): string {
		return $this->upsert('place', ['name' => $name], null, $userId);
	}

	private function collection(string $name = 'C', ?string $userId = null): string {
		return $this->upsert('collection', ['name' => $name], null, $userId);
	}

	private function link(string $placeId, string $collectionId): string {
		return $this->upsert('membership', ['placeId' => $placeId, 'collectionId' => $collectionId]);
	}

	/** Allocates a real version of the user (as later writers will) and runs $write with it. */
	private function withVersion(callable $write): int {
		$this->connection->beginTransaction();
		$version = $this->clock->next($this->userId);
		$write($version);
		$this->connection->commit();
		return $version;
	}

	/** As the job that deletes the old tombstones leaves it. */
	private function purgedUpTo(int $version): void {
		$states = Server::get(UserStateRepository::class);
		$state = $states->getOrCreate($this->userId);
		$state->purgedVersion = $version;
		$states->update($state);
	}

	/** @param array<string, mixed> $page @return list<string> */
	private function ids(array $page, string $section, string $table): array {
		/** @var array<string, list<mixed>> $list */
		$list = $page[$section];
		$ids = [];
		foreach ($list[$table] as $item) {
			$ids[] = is_array($item) ? (string)$item['id'] : (string)$item;
		}
		sort($ids);
		return $ids;
	}

	/** @param list<string> $ids @return list<string> */
	private function sorted(array $ids): array {
		sort($ids);
		return $ids;
	}

	/** @param array<string, mixed> $page */
	private function assertEmptyPage(array $page): void {
		$this->assertSame(['places' => [], 'collections' => [], 'memberships' => [], 'photos' => [], 'categories' => [], 'trips' => [], 'stops' => [], 'tripPhotos' => [], 'checklistItems' => [], 'checklistTemplates' => [], 'bookings' => [], 'expenses' => [], 'travel' => [], 'settings' => null], $page['changes']);
		$this->assertSame(['places' => [], 'collections' => [], 'memberships' => [], 'photos' => [], 'categories' => [], 'trips' => [], 'stops' => [], 'tripPhotos' => [], 'checklistItems' => [], 'checklistTemplates' => [], 'bookings' => [], 'expenses' => []], $page['deleted']);
	}

	public function testInitialPullReturnsEverythingLive(): void {
		$a = $this->place('A');
		$b = $this->place('B');
		$c = $this->collection();
		$m = $this->link($a, $c);

		$page = $this->pull->pull($this->userId, 0);

		$this->assertFalse($page['reset']);
		$this->assertFalse($page['hasMore']);
		$this->assertSame($this->clock->current($this->userId), $page['cursor']);
		$this->assertSame($this->sorted([$a, $b]), $this->ids($page, 'changes', 'places'));
		$this->assertSame([$c], $this->ids($page, 'changes', 'collections'));
		$this->assertSame([$m], $this->ids($page, 'changes', 'memberships'));
		$this->assertSame([], $page['changes']['photos']);
		$this->assertSame([], $page['changes']['travel']);
		$this->assertNull($page['changes']['settings']);
		$this->assertSame(['places' => [], 'collections' => [], 'memberships' => [], 'photos' => [], 'categories' => [], 'trips' => [], 'stops' => [], 'tripPhotos' => [], 'checklistItems' => [], 'checklistTemplates' => [], 'bookings' => [], 'expenses' => []], $page['deleted']);

		$placeA = null;
		foreach ($page['changes']['places'] as $place) {
			if ($place['id'] === $a) {
				$placeA = $place;
			}
		}
		$this->assertIsArray($placeA);
		$this->assertSame('A', $placeA['name']);
		$this->assertFalse($placeA['deleted']);
		$this->assertArrayNotHasKey('userId', $placeA);
		$this->assertArrayNotHasKey('fieldVersions', $placeA);
		$this->assertSame(['placeId' => $a, 'collectionId' => $c], array_intersect_key($page['changes']['memberships'][0], ['placeId' => 1, 'collectionId' => 1]));
	}

	public function testIncrementalPullReturnsOnlyNewer(): void {
		$old = $this->place('old');
		$cursor = $this->pull->pull($this->userId, 0)['cursor'];

		$new = $this->place('new');
		$this->rename($old, 'renamed');
		$c = $this->collection();

		$page = $this->pull->pull($this->userId, $cursor);
		$this->assertFalse($page['reset']);
		$this->assertFalse($page['hasMore']);
		$this->assertSame($this->clock->current($this->userId), $page['cursor']);
		$this->assertSame($this->sorted([$old, $new]), $this->ids($page, 'changes', 'places'));
		$this->assertSame([$c], $this->ids($page, 'changes', 'collections'));
		foreach ($page['changes']['places'] as $place) {
			$this->assertGreaterThan($cursor, $place['version']);
		}

		// Nothing changed since: the cursor stays as given, not 0.
		$again = $this->pull->pull($this->userId, $page['cursor']);
		$this->assertSame($page['cursor'], $again['cursor']);
		$this->assertFalse($again['hasMore']);
		$this->assertFalse($again['reset']);
		$this->assertEmptyPage($again);
	}

	public function testDeletedGoToDeletedList(): void {
		$p = $this->place();
		$c = $this->collection();
		$m = $this->link($p, $c);
		$kept = $this->place('kept');
		$cursor = $this->pull->pull($this->userId, 0)['cursor'];

		$this->delete('collection', $c);
		$this->delete('place', $p);

		$page = $this->pull->pull($this->userId, $cursor);
		$this->assertSame([$p], $page['deleted']['places']);
		$this->assertSame([$c], $page['deleted']['collections']);
		$this->assertSame([$m], $page['deleted']['memberships']);
		$this->assertSame([], $page['changes']['places']);
		$this->assertSame([], $page['changes']['collections']);
		$this->assertSame([], $page['changes']['memberships']);

		// An initial pull never lists tombstones as changes, only as deleted ids.
		$full = $this->pull->pull($this->userId, 0);
		$this->assertSame([$kept], $this->ids($full, 'changes', 'places'));
		$this->assertSame([$p], $full['deleted']['places']);
	}

	public function testDeletingACategoryPullsItsTombstoneAndItsPlacesInGeneral(): void {
		$category = $this->upsert('category', ['name' => 'Restaurants', 'icon' => 'coffee', 'color' => 'brown']);
		$place = $this->upsert('place', ['name' => 'Casa Lucio', 'category' => $category]);
		$initial = $this->pull->pull($this->userId, 0);
		$this->assertSame([$category], $this->ids($initial, 'changes', 'categories'));
		$this->assertSame(['name' => 'Restaurants', 'icon' => 'coffee', 'color' => 'brown'], array_intersect_key($initial['changes']['categories'][0], ['name' => 1, 'icon' => 1, 'color' => 1]));

		$version = $this->delete('category', $category);

		$page = $this->pull->pull($this->userId, $initial['cursor']);
		$this->assertSame([$category], $page['deleted']['categories']);
		$this->assertSame([$place], $this->ids($page, 'changes', 'places'));
		$this->assertSame('general', $page['changes']['places'][0]['category']);
		$this->assertSame($version, $page['changes']['places'][0]['version']);
	}

	public function testTripsWithTheirStopsAndPhotosArePulledAndDeletedTogether(): void {
		$trip = $this->upsert('trip', ['name' => 'Iceland']);
		$stop = $this->upsert('stop', ['tripId' => $trip, 'name' => 'Geysir']);
		$photo = TripPhotoRows::insert($this->userId, $trip);
		$initial = $this->pull->pull($this->userId, 0);
		$this->assertSame([$trip], $this->ids($initial, 'changes', 'trips'));
		$this->assertSame([$stop], $this->ids($initial, 'changes', 'stops'));
		$this->assertSame('Geysir', $initial['changes']['stops'][0]['name']);
		$this->assertSame([$photo], $this->ids($initial, 'changes', 'tripPhotos'));
		$this->assertSame(42, $initial['changes']['tripPhotos'][0]['fileId']);

		$this->delete('trip', $trip);

		$page = $this->pull->pull($this->userId, $initial['cursor']);
		$this->assertSame([$trip], $page['deleted']['trips']);
		$this->assertSame([$stop], $page['deleted']['stops']);
		$this->assertSame([$photo], $page['deleted']['tripPhotos']);
	}

	public function testPageNeverSplitsAVersion(): void {
		$p = $this->place();
		$memberships = [];
		for ($i = 0; $i < 3; $i++) {
			$memberships[] = $this->link($p, $this->collection('C' . $i));
		}
		$cursor = $this->pull->pull($this->userId, 0)['cursor'];
		$deleteVersion = $this->delete('place', $p);
		$after = $this->place('after');

		$page = $this->pull->pull($this->userId, $cursor, 2);
		$this->assertSame([$p], $page['deleted']['places']);
		$this->assertSame($this->sorted($memberships), $this->sorted($page['deleted']['memberships']));
		$this->assertSame($deleteVersion, $page['cursor']);
		$this->assertTrue($page['hasMore']);
		$this->assertSame([], $page['changes']['places']);

		$next = $this->pull->pull($this->userId, $page['cursor'], 2);
		$this->assertSame([$after], $this->ids($next, 'changes', 'places'));
		$this->assertFalse($next['hasMore']);
	}

	public function testAVersionOfMoreRowsThanAPageAndItsBatchesIsPulledWhole(): void {
		$this->place('before');
		$cursor = $this->pull->pull($this->userId, 0)['cursor'];
		// The page is cut at its limit inside the version; the rest takes more than two full batches.
		$many = CollectionRows::insert($this->userId, PullService::MAX_LIMIT * 3 + 5);
		$after = $this->place('after');

		$page = $this->pull->pull($this->userId, $cursor, PullService::MAX_LIMIT);

		$this->assertSame($many['ids'], $this->ids($page, 'changes', 'collections'));
		$this->assertSame([$many['version'], true], [$page['cursor'], $page['hasMore']]);
		$this->assertSame([], $page['changes']['places'], 'neither the place before the cursor nor the one after the version');
		$this->assertSame([$after], $this->ids($this->pull->pull($this->userId, $page['cursor']), 'changes', 'places'));
	}

	public function testHasMoreAndCursorChain(): void {
		$places = [];
		for ($i = 0; $i < 3; $i++) {
			$places[] = $this->place('P' . $i);
		}
		$c = $this->collection();
		$m = $this->link($places[0], $c);
		$this->delete('place', $places[1]);
		$this->rename($places[2], 'P2b');
		$photoId = Uuid::v7();
		$this->withVersion(function (int $version) use ($photoId, $places): void {
			$this->insertPhoto($photoId, $places[0], $version);
		});
		$this->withVersion(function (int $version) use ($places): void {
			$this->insertTravel($places[0], $version);
		});
		$this->withVersion(function (int $version): void {
			$this->setSettings($version, 40.5, -3.5, 'Home');
		});

		$full = $this->pull->pull($this->userId, 0);
		$this->assertFalse($full['hasMore']);

		$cursor = 0;
		$seen = ['changes' => [], 'deleted' => []];
		$settings = null;
		for ($round = 0; $round < 50; $round++) {
			$page = $this->pull->pull($this->userId, $cursor, 1);
			$this->assertFalse($page['reset']);
			$this->assertGreaterThan($cursor, $page['cursor']);
			$cursor = $page['cursor'];
			foreach (['places', 'collections', 'memberships', 'photos', 'categories', 'trips', 'stops', 'tripPhotos', 'checklistItems', 'checklistTemplates', 'bookings', 'expenses'] as $table) {
				foreach ($page['changes'][$table] as $row) {
					// Later versions of the same row replace earlier ones, like on a client.
					$seen['changes'][$table][(string)$row['id']] = $row;
					unset($seen['deleted'][$table][(string)$row['id']]);
				}
				foreach ($page['deleted'][$table] as $id) {
					$seen['deleted'][$table][$id] = true;
					unset($seen['changes'][$table][$id]);
				}
			}
			foreach ($page['changes']['travel'] as $travel) {
				$seen['changes']['travel'][(string)$travel['placeId']] = $travel;
			}
			$settings = $page['changes']['settings'] ?? $settings;
			if (!$page['hasMore']) {
				break;
			}
		}
		$this->assertLessThan(50, $round);
		$this->assertSame($full['cursor'], $cursor);

		foreach (['places', 'collections', 'memberships', 'photos', 'categories', 'trips', 'stops', 'tripPhotos', 'checklistItems', 'checklistTemplates', 'bookings', 'expenses'] as $table) {
			$this->assertEqualsCanonicalizing($full['changes'][$table], array_values($seen['changes'][$table] ?? []), $table);
			$this->assertEqualsCanonicalizing($full['deleted'][$table], array_keys($seen['deleted'][$table] ?? []), $table);
		}
		$this->assertEqualsCanonicalizing($full['changes']['travel'], array_values($seen['changes']['travel'] ?? []));
		$this->assertSame($full['changes']['settings'], $settings);

		$this->assertSame($this->sorted([$places[0], $places[2]]), $this->ids($full, 'changes', 'places'));
		$this->assertSame([$places[1]], $full['deleted']['places']);
		$this->assertSame([$m], $this->ids($full, 'changes', 'memberships'));
		$this->assertSame([$photoId], $this->ids($full, 'changes', 'photos'));
	}

	public function testChildRowsCanArriveBeforeTheirParentAcrossPages(): void {
		// Rows carry only their latest version: editing the parents after their children were
		// written moves the parents to later pages.
		$place = $this->place('Parent');
		$collection = $this->collection('Parent');
		$membership = $this->link($place, $collection);
		$photo = $this->upsert('photo', ['placeId' => $place]);
		$this->withVersion(function (int $version) use ($place): void {
			$this->insertTravel($place, $version);
		});
		$this->rename($place, 'Parent renamed');
		$renamed = $this->writer->apply($this->userId, new Mutation('collection', $collection, 'upsert', $this->clock->current($this->userId), ['name' => 'Renamed']));
		$this->assertSame(ApplyResult::APPLIED, $renamed->status);

		$full = $this->pull->pull($this->userId, 0);
		$cursor = 0;
		$arrival = [];
		$union = ['places' => [], 'collections' => [], 'memberships' => [], 'photos' => [], 'categories' => [], 'trips' => [], 'stops' => [], 'tripPhotos' => [], 'checklistItems' => [], 'checklistTemplates' => [], 'bookings' => [], 'expenses' => [], 'travel' => []];
		for ($round = 1; $round < 50; $round++) {
			$page = $this->pull->pull($this->userId, $cursor, 1);
			$cursor = $page['cursor'];
			foreach (['places', 'collections', 'memberships', 'photos', 'categories', 'trips', 'stops', 'tripPhotos', 'checklistItems', 'checklistTemplates', 'bookings', 'expenses'] as $table) {
				foreach ($page['changes'][$table] as $row) {
					$arrival[$table . ':' . (string)$row['id']] ??= $round;
					$union[$table][(string)$row['id']] = $row;
				}
			}
			foreach ($page['changes']['travel'] as $travel) {
				$arrival['travel:' . $travel['placeId']] ??= $round;
				$union['travel'][$travel['placeId']] = $travel;
			}
			if (!$page['hasMore']) {
				break;
			}
		}

		// The children came on earlier pages than their parents (a client must keep them)...
		$this->assertLessThan($arrival['places:' . $place], $arrival['memberships:' . $membership]);
		$this->assertLessThan($arrival['collections:' . $collection], $arrival['memberships:' . $membership]);
		$this->assertLessThan($arrival['places:' . $place], $arrival['photos:' . $photo]);
		$this->assertLessThan($arrival['places:' . $place], $arrival['travel:' . $place]);
		// ...and the union of the pages is the full state.
		$this->assertSame($full['cursor'], $cursor);
		foreach (['places', 'collections', 'memberships', 'photos', 'categories', 'trips', 'stops', 'tripPhotos', 'checklistItems', 'checklistTemplates', 'bookings', 'expenses', 'travel'] as $table) {
			$this->assertEqualsCanonicalizing($full['changes'][$table], array_values($union[$table]), $table);
		}
		$this->assertSame('Parent renamed', $union['places'][$place]['name']);
	}

	public function testTravelAndSettingsAreIncluded(): void {
		$p = $this->place();
		$cursor = $this->pull->pull($this->userId, 0)['cursor'];
		$this->assertNull($this->pull->pull($this->userId, 0)['changes']['settings']);

		$travelVersion = $this->withVersion(function (int $version) use ($p): void {
			$this->insertTravel($p, $version);
		});
		$settingsVersion = $this->withVersion(function (int $version): void {
			$this->setSettings($version, 40.25, -3.75, null);
		});

		$page = $this->pull->pull($this->userId, $cursor);
		$this->assertSame([['placeId' => $p, 'durationS' => 3600, 'distanceM' => 90000, 'status' => 'ok', 'version' => $travelVersion]], $page['changes']['travel']);
		$this->assertSame(['home' => ['lat' => 40.25, 'lon' => -3.75, 'label' => null], 'photoFolder' => 'Tripbook', 'matchRadiusM' => 300, 'version' => $settingsVersion], $page['changes']['settings']);
		$this->assertSame($settingsVersion, $page['cursor']);

		// Only the travel change is newer than the travel cursor: settings come again, travel not.
		$afterTravel = $this->pull->pull($this->userId, $travelVersion);
		$this->assertSame([], $afterTravel['changes']['travel']);
		$this->assertNotNull($afterTravel['changes']['settings']);
		$this->assertEmptyPage($this->pull->pull($this->userId, $settingsVersion));

		$cleared = $this->withVersion(function (int $version): void {
			$this->setSettings($version, null, null, null);
		});
		$page = $this->pull->pull($this->userId, $settingsVersion);
		$this->assertSame(['home' => null, 'photoFolder' => 'Tripbook', 'matchRadiusM' => 300, 'version' => $cleared], $page['changes']['settings']);
	}

	public function testCursorBeforePurgeRequestsReset(): void {
		$this->place('a');
		$cursor = $this->pull->pull($this->userId, 0)['cursor'];
		$this->place('b');
		$this->place('c');
		$states = Server::get(UserStateRepository::class);
		$state = $states->getOrCreate($this->userId);
		$state->purgedVersion = $cursor + 1;
		$states->update($state);

		$page = $this->pull->pull($this->userId, $cursor);
		$this->assertTrue($page['reset']);
		$this->assertSame(0, $page['cursor']);
		$this->assertFalse($page['hasMore']);
		$this->assertEmptyPage($page);

		// Cursor 0 and a cursor at (or past) the purged version still work.
		$this->assertFalse($this->pull->pull($this->userId, 0)['reset']);
		$this->assertCount(3, $this->pull->pull($this->userId, 0)['changes']['places']);
		$atPurge = $this->pull->pull($this->userId, $cursor + 1);
		$this->assertFalse($atPurge['reset']);
		$this->assertCount(1, $atPurge['changes']['places']);
	}

	public function testCursorBeforeAPurgeTheClientKnowsOfIsNotReset(): void {
		$this->place('A');
		$this->place('B');
		$this->place('C');
		$this->purgedUpTo(3);

		$first = $this->pull->pull($this->userId, 0, 1);
		$this->assertSame(3, $first['purgedVersion']);
		$this->assertSame(1, $first['cursor']);

		$second = $this->pull->pull($this->userId, 1, 1, 3);
		$this->assertFalse($second['reset']);
		$this->assertCount(1, $second['changes']['places']);

		// It says that it knew an older one, or nothing at all: it may have missed a deletion.
		$this->assertTrue($this->pull->pull($this->userId, 1, 1, 2)['reset']);
		$this->assertTrue($this->pull->pull($this->userId, 1, 1)['reset']);
	}

	public function testAPurgeDuringADownloadFromZeroRequestsReset(): void {
		$this->place('A');
		$this->place('B');
		$this->place('C');
		$this->purgedUpTo(2);
		$first = $this->pull->pull($this->userId, 0, 1);

		$this->purgedUpTo(3);

		$second = $this->pull->pull($this->userId, $first['cursor'], 1, $first['purgedVersion']);
		$this->assertTrue($second['reset']);
		$this->assertSame(3, $second['purgedVersion']);
		$this->assertEmptyPage($second);

		// Past the new mark there is nothing to have missed.
		$this->assertFalse($this->pull->pull($this->userId, 3, 1, $first['purgedVersion'])['reset']);
	}

	public function testCursorFromTheFutureRequestsReset(): void {
		$this->place();
		$current = $this->clock->current($this->userId);

		$page = $this->pull->pull($this->userId, $current + 1);
		$this->assertTrue($page['reset']);
		$this->assertSame(0, $page['cursor']);
		$this->assertFalse($page['hasMore']);
		$this->assertEmptyPage($page);

		// Unknown user (version 0) with a non-zero cursor: also reset; cursor 0: empty, not reset.
		$unknown = 'pull-unknown-' . bin2hex(random_bytes(6));
		$this->assertTrue($this->pull->pull($unknown, 5)['reset']);
		$empty = $this->pull->pull($unknown, 0);
		$this->assertFalse($empty['reset']);
		$this->assertSame(0, $empty['cursor']);
		$this->assertFalse($empty['hasMore']);
		$this->assertEmptyPage($empty);
	}

	public function testOtherUsersRowsNeverAppear(): void {
		$mine = $this->place('mine');
		$theirPlace = $this->place('theirs', $this->otherUserId);
		$theirCollection = $this->collection('theirs', $this->otherUserId);
		$this->upsert('membership', ['placeId' => $theirPlace, 'collectionId' => $theirCollection], null, $this->otherUserId);
		$this->writer->apply($this->otherUserId, new Mutation('place', $this->place('gone', $this->otherUserId), 'delete', null, []));

		$page = $this->pull->pull($this->userId, 0);
		$this->assertSame([$mine], $this->ids($page, 'changes', 'places'));
		$this->assertSame([], $page['changes']['collections']);
		$this->assertSame([], $page['changes']['memberships']);
		$this->assertSame(['places' => [], 'collections' => [], 'memberships' => [], 'photos' => [], 'categories' => [], 'trips' => [], 'stops' => [], 'tripPhotos' => [], 'checklistItems' => [], 'checklistTemplates' => [], 'bookings' => [], 'expenses' => []], $page['deleted']);
		$this->assertFalse($page['hasMore']);
	}

	public function testLimitIsClampedAndReadsRunInATransactionThatIsClosed(): void {
		$this->place('a');
		$this->place('b');

		$tiny = $this->pull->pull($this->userId, 0, 0);
		$this->assertCount(1, $tiny['changes']['places']);
		$this->assertTrue($tiny['hasMore']);

		$huge = $this->pull->pull($this->userId, 0, 1_000_000);
		$this->assertCount(2, $huge['changes']['places']);
		$this->assertFalse($this->connection->inTransaction());
	}

	public function testWriteCommittedDuringPaginatedPullArrivesOnSubsequentPage(): void {
		$a = $this->place('A');
		$b = $this->place('B');

		// Page 1 returns A (version 1) while B (version 2) remains.
		$page1 = $this->pull->pull($this->userId, 0, 1);
		$this->assertSame([$a], $this->ids($page1, 'changes', 'places'));
		$this->assertTrue($page1['hasMore']);

		// While the client paginates, a new place C is created and A is renamed (versions 3 and 4).
		$c = $this->place('C');
		$this->rename($a, 'A updated');

		$cursor = $page1['cursor'];
		$seen = [$a => $page1['changes']['places'][0]];
		for ($round = 0; $round < 10; $round++) {
			$page = $this->pull->pull($this->userId, $cursor, 1);
			$this->assertFalse($page['reset']);
			$cursor = $page['cursor'];
			foreach ($page['changes']['places'] as $row) {
				$seen[(string)$row['id']] = $row;
			}
			if (!$page['hasMore']) {
				break;
			}
		}

		$this->assertSame($this->clock->current($this->userId), $cursor);
		$this->assertSame($this->sorted([$a, $b, $c]), $this->sorted(array_keys($seen)));
		$this->assertSame('A updated', $seen[$a]['name']);
		$this->assertSame('B', $seen[$b]['name']);
		$this->assertSame('C', $seen[$c]['name']);
	}

	public function testPurgeCommittedDuringPaginatedPullRequestsReset(): void {
		$this->place('A');
		$this->place('B');
		$this->place('C');

		// Client already synced version 1 and starts pulling from cursor 1.
		$page1 = $this->pull->pull($this->userId, 1, 1);
		$this->assertFalse($page1['reset']);
		$this->assertSame(2, $page1['cursor']);
		$this->assertTrue($page1['hasMore']);

		// Before page 2, a purge advances purgedVersion past the client's next cursor.
		$states = Server::get(UserStateRepository::class);
		$state = $states->getOrCreate($this->userId);
		$state->purgedVersion = 3;
		$states->update($state);

		$page2 = $this->pull->pull($this->userId, $page1['cursor'], 1);
		$this->assertTrue($page2['reset']);
		$this->assertSame(0, $page2['cursor']);
		$this->assertFalse($page2['hasMore']);
		$this->assertEmptyPage($page2);

		// Re-syncing from cursor 0 succeeds with all live rows.
		$full = $this->pull->pull($this->userId, 0);
		$this->assertFalse($full['reset']);
		$this->assertCount(3, $full['changes']['places']);
	}

	public function testRowUpdatedBetweenKeyPlanAndHydrationSetsHasMoreAndDefersRow(): void {
		$a = $this->place('A');
		$b = $this->place('B');
		$bVersion = $this->clock->current($this->userId);

		// Simulate a concurrent update to B committing after key planning (step 1) and before hydration (step 3):
		// intercept the places repository's second query (findOwnedByIds) to bump B's version beyond H.
		$real = $this->connection;
		$userId = $this->userId;
		$queries = 0;
		$hooked = $this->createMock(IDBConnection::class);
		$hooked->method('getQueryBuilder')->willReturnCallback(function () use ($real, $userId, $b, $bVersion, &$queries): IQueryBuilder {
			if (++$queries === 2) {
				$newVersion = $bVersion + 1;
				$qb = $real->getQueryBuilder();
				$qb->update('tripbook_places')
					->set('name', $qb->createNamedParameter('B concurrent'))
					->set('version', $qb->createNamedParameter($newVersion, IQueryBuilder::PARAM_INT))
					->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
					->andWhere($qb->expr()->eq('id', $qb->createNamedParameter($b)))
					->executeStatement();
				$qbState = $real->getQueryBuilder();
				$qbState->update('tripbook_users')
					->set('version', $qbState->createNamedParameter($newVersion, IQueryBuilder::PARAM_INT))
					->where($qbState->expr()->eq('user_id', $qbState->createNamedParameter($userId)))
					->executeStatement();
			}
			return $real->getQueryBuilder();
		});
		$hookedPlaces = new PlaceRepository($hooked, Server::get(EntityManager::class));
		$pull = $this->pullServiceWith([PlaceRepository::class => $hookedPlaces]);

		$page = $pull->pull($this->userId, 0);
		// B's version changed between key planning and hydration: omitted from this page, hasMore flagged.
		$this->assertFalse($page['reset']);
		$this->assertTrue($page['hasMore']);
		$this->assertSame($bVersion, $page['cursor']);
		$this->assertSame([$a], $this->ids($page, 'changes', 'places'));

		// The next pull picks up the concurrently updated B.
		$next = $this->pull->pull($this->userId, $page['cursor']);
		$this->assertFalse($next['hasMore']);
		$this->assertSame([$b], $this->ids($next, 'changes', 'places'));
		$this->assertSame('B concurrent', $next['changes']['places'][0]['name']);
	}

	public function testPurgeCommittedBetweenInitialCheckAndEndOfPullRequestsReset(): void {
		$this->place('A');
		$cursor = $this->pull->pull($this->userId, 0)['cursor'];
		$this->place('B');

		// Simulate a purge raising purged_version past $cursor while pull() is reading (before step 4's re-check).
		$real = $this->connection;
		$userId = $this->userId;
		$queries = 0;
		$hooked = $this->createMock(IDBConnection::class);
		$hooked->method('getQueryBuilder')->willReturnCallback(function () use ($real, $userId, $cursor, &$queries): IQueryBuilder {
			if (++$queries === 2) {
				$qb = $real->getQueryBuilder();
				$qb->update('tripbook_users')
					->set('purged_version', $qb->createNamedParameter($cursor + 1, IQueryBuilder::PARAM_INT))
					->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
					->executeStatement();
			}
			return $real->getQueryBuilder();
		});
		$hookedPlaces = new PlaceRepository($hooked, Server::get(EntityManager::class));
		$pull = $this->pullServiceWith([PlaceRepository::class => $hookedPlaces]);

		$page = $pull->pull($this->userId, $cursor);
		$this->assertTrue($page['reset']);
		$this->assertSame(0, $page['cursor']);
		$this->assertFalse($page['hasMore']);
		$this->assertEmptyPage($page);
	}

	/**
	 * @param array<class-string, object> $overrides
	 */
	private function pullServiceWith(array $overrides): PullService {
		$reflection = new \ReflectionClass(PullService::class);
		$constructor = $reflection->getConstructor();
		$this->assertNotNull($constructor);
		$arguments = [];
		foreach ($constructor->getParameters() as $parameter) {
			$type = $parameter->getType();
			$this->assertInstanceOf(\ReflectionNamedType::class, $type);
			$name = $type->getName();
			$arguments[] = $overrides[$name] ?? Server::get($name);
		}
		return $reflection->newInstanceArgs($arguments);
	}

	private function insertPhoto(string $id, string $placeId, int $version): void {
		$photo = new Photo();
		$photo->id = $id;
		$photo->userId = $this->userId;
		$photo->placeId = $placeId;
		$photo->position = 0;
		$photo->version = $version;
		$photo->createdAt = new \DateTimeImmutable('2026-11-25T10:00:00+00:00');
		$photo->updatedAt = $photo->createdAt;
		Server::get(PhotoRepository::class)->insert($photo);
	}

	private function insertTravel(string $placeId, int $version): void {
		$travel = new Travel();
		$travel->placeId = $placeId;
		$travel->userId = $this->userId;
		$travel->durationS = 3600;
		$travel->distanceM = 90000;
		$travel->status = 'ok';
		$travel->version = $version;
		Server::get(TravelRepository::class)->insert($travel);
	}

	private function setSettings(int $version, ?float $lat, ?float $lon, ?string $label): void {
		$states = Server::get(UserStateRepository::class);
		$state = $states->getOrCreate($this->userId);
		$state->homeLat = $lat;
		$state->homeLon = $lon;
		$state->homeLabel = $label;
		$state->settingsVersion = $version;
		$states->update($state);
	}
}
