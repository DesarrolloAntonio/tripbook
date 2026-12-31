<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Integration\Controller;

use OCA\Tripbook\Service\TripPhotoImporter;
use OCA\Tripbook\Sync\Uuid;
use OCA\Tripbook\Tests\Integration\TripPhotoRows;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Server;

final class TripControllerTest extends OcsHttpTestCase {
	private const string FIXTURES = __DIR__ . '/../../fixtures/trip/';

	#[\Override]
	protected function tearDown(): void {
		parent::tearDown();
		foreach ([$this->userId, $this->otherUserId] as $userId) {
			$folder = Server::get(IRootFolder::class)->getUserFolder($userId);
			if ($folder->nodeExists('Iceland')) {
				$folder->get('Iceland')->delete();
			}
		}
	}

	/** @return array<string, mixed> */
	private function createTrip(string $name = 'Iceland', ?string $user = null): array {
		$created = $this->request('POST', '/trips', ['name' => $name], [], $user);
		$this->assertSame(201, $created['status'], json_encode($created['data']));
		/** @var array<string, mixed> */
		return $created['data'];
	}

	private function folder(?string $user = null): Folder {
		$root = Server::get(IRootFolder::class)->getUserFolder($user ?? $this->userId);
		$folder = $root->nodeExists('Iceland') ? $root->get('Iceland') : $root->newFolder('Iceland');
		$this->assertInstanceOf(Folder::class, $folder);
		return $folder;
	}

	private function upload(string $fixture, ?string $user = null): int {
		return $this->folder($user)->newFile($fixture, (string)file_get_contents(self::FIXTURES . $fixture))->getId();
	}

	public function testTripCrudAndConflict(): void {
		$created = $this->createTrip();
		$id = (string)$created['id'];
		$this->assertTrue(Uuid::isV7($id));

		$this->assertSame(428, $this->request('PUT', '/trips/' . $id, ['name' => 'x'])['status']);
		$updated = $this->request('PUT', '/trips/' . $id, ['notes' => 'Ring road'], ['If-Match: "' . $created['version'] . '"']);
		$this->assertSame(200, $updated['status']);
		$this->assertSame('Ring road', $updated['data']['notes']);
		$this->assertSame(412, $this->request('PUT', '/trips/' . $id, ['notes' => 'Other'], ['If-Match: "' . $created['version'] . '"'])['status']);
		$this->assertSame(400, $this->request('PUT', '/trips/' . $id, ['startDate' => '2026-02-30'], ['If-Match: "' . $updated['data']['version'] . '"'])['status']);

		$this->assertSame(404, $this->request('GET', '/trips/' . $id, null, [], $this->otherUserId)['status']);
		$this->assertSame(404, $this->request('DELETE', '/trips/' . $id, null, [], $this->otherUserId)['status']);
		$this->assertSame(200, $this->request('DELETE', '/trips/' . $id)['status']);
		$this->assertSame(404, $this->request('GET', '/trips/' . $id)['status']);
		$this->assertSame(400, $this->request('POST', '/trips', ['name' => ''])['status']);
	}

	public function testImportingAlbumFilesAndReadingTheTrip(): void {
		$trip = $this->createTrip();
		$fileIds = [$this->upload('day2-no-position.jpg'), $this->upload('day1-geotagged.jpg'), $this->upload('day2-geotagged.jpg')];

		$imported = $this->request('POST', '/trips/' . $trip['id'] . '/photos', ['fileIds' => $fileIds, 'album' => 'Iceland 2026']);

		$this->assertSame(200, $imported['status'], json_encode($imported['data']));
		$this->assertSame(['added' => 3, 'restored' => 0, 'skipped' => 0], array_intersect_key($imported['data'], ['added' => 1, 'restored' => 1, 'skipped' => 1]));
		$this->assertEquals(['kind' => 'album', 'ref' => 'Iceland 2026'], $imported['data']['trip']['source']);

		$shown = $this->request('GET', '/trips/' . $trip['id']);
		$this->assertSame(200, $shown['status']);
		$this->assertSame(['2026-08-12T23:59:00', '2026-08-13T00:01:00', '2026-08-13T12:30:00'], array_column($shown['data']['photos'], 'takenAt'), 'ordered by when they were taken');
		$this->assertNull($shown['data']['photos'][2]['latitude']);
		$stopIds = array_column($shown['data']['stops'], 'id');
		$this->assertCount(2, $stopIds);
		$this->assertEqualsCanonicalizing($stopIds, [$shown['data']['photos'][0]['stopId'], $shown['data']['photos'][1]['stopId']], 'one stop where each located photo was taken');

		$listed = $this->request('GET', '/trips');
		$this->assertSame(200, $listed['status']);
		$this->assertSame([[
			'id' => $trip['id'],
			'photoCount' => 3,
			'firstTakenAt' => '2026-08-12T23:59:00',
			'lastTakenAt' => '2026-08-13T12:30:00',
			'firstPhotoId' => $shown['data']['photos'][0]['id'],
			'stopCount' => 2,
			'shared' => false,
		]], array_map(
			static fn (array $t): array => array_intersect_key($t, [
				'id' => 1,
				'photoCount' => 1,
				'firstTakenAt' => 1,
				'lastTakenAt' => 1,
				'firstPhotoId' => 1,
				'stopCount' => 1,
				'shared' => 1,
			]),
			$listed['data'],
		));
		$this->assertSame(200, $this->request('POST', '/trips/' . $trip['id'] . '/share')['status']);
		$this->assertTrue($this->request('GET', '/trips')['data'][0]['shared']);
		$this->assertSame([], $this->request('GET', '/trips', null, [], $this->otherUserId)['data']);
	}

	public function testGroupingPutsThePhotosLeftWithoutAStopIntoStops(): void {
		$trip = $this->createTrip();
		$photoId = TripPhotoRows::insert($this->userId, $trip['id'], 42, '2026-08-12T10:00:00', 64.3104, -20.3024);
		$path = '/trips/' . $trip['id'] . '/stops/group';

		$grouped = $this->request('POST', $path);

		$this->assertSame(200, $grouped['status'], json_encode($grouped['data']));
		$this->assertCount(1, $grouped['data']['stops']);
		$this->assertSame([['id' => $photoId, 'stopId' => $grouped['data']['stops'][0]['id']]], array_map(
			static fn (array $photo): array => ['id' => $photo['id'], 'stopId' => $photo['stopId']],
			$grouped['data']['photos'],
		));
		$this->assertSame(404, $this->request('POST', $path, null, [], $this->otherUserId)['status']);
	}

	public function testNamingStopsOfATripWithoutUnnamedOnesAsksNobody(): void {
		$trip = $this->createTrip();
		$path = '/trips/' . $trip['id'] . '/stops/name';

		$named = $this->request('POST', $path);

		$this->assertSame(200, $named['status'], json_encode($named['data']));
		$this->assertSame(['stops' => [], 'next' => null], $named['data']);
		$this->assertSame(404, $this->request('POST', $path, null, [], $this->otherUserId)['status']);
	}

	public function testATripWithOneStopHasNoRoute(): void {
		$trip = $this->createTrip();
		TripPhotoRows::insert($this->userId, $trip['id'], 42, '2026-08-12T10:00:00', 64.3104, -20.3024);
		$this->request('POST', '/trips/' . $trip['id'] . '/stops/group');
		$path = '/trips/' . $trip['id'] . '/route';

		$route = $this->request('GET', $path);

		$this->assertSame(200, $route['status'], json_encode($route['data']));
		$this->assertSame(['distanceM' => 0, 'segments' => [], 'legs' => []], $route['data']);
		$this->assertSame(404, $this->request('GET', $path, null, [], $this->otherUserId)['status']);
	}

	public function testARouteCanBeScopedToOneDayAndRefusesAnInvalidDay(): void {
		$trip = $this->createTrip();
		TripPhotoRows::insert($this->userId, (string)$trip['id'], 42, '2026-08-12T10:00:00', 64.3104, -20.3024);
		TripPhotoRows::insert($this->userId, (string)$trip['id'], 43, '2026-08-13T10:00:00', 64.3271, -20.1199);
		$this->request('POST', '/trips/' . $trip['id'] . '/stops/group');
		$path = '/trips/' . $trip['id'] . '/route';

		$day = $this->request('GET', $path . '?day=2026-08-12');
		$this->assertSame(200, $day['status'], json_encode($day['data']));
		$this->assertSame(['distanceM' => 0, 'segments' => [], 'legs' => []], $day['data']);

		$bad = $this->request('GET', $path . '?day=yesterday');
		$this->assertSame(400, $bad['status']);
	}

	public function testStopsCanBeCreatedByHandFromPlacesAndJoinedIntoARoute(): void {
		$trip = $this->createTrip();
		$first = $this->createPlace('Hallstatt', 47.5622, 13.6493);
		$second = $this->createPlace('Salzburg', 47.7995, 13.0434);
		$path = '/trips/' . $trip['id'] . '/stops';

		$created1 = $this->request('POST', $path, ['placeId' => $first['id'], 'date' => '2026-07-13', 'note' => 'Morning by the lake']);
		$this->assertSame(201, $created1['status'], json_encode($created1['data']));
		$this->assertSame('confirmed', $created1['data']['stop']['match']);
		$this->assertSame('2026-07-13', $created1['data']['stop']['date']);
		$this->assertSame('Morning by the lake', $created1['data']['stop']['note']);
		$this->assertSame('visited', $created1['data']['place']['status']);

		$created2 = $this->request('POST', $path, ['placeId' => $second['id'], 'date' => '2026-07-13']);
		$this->assertSame(201, $created2['status'], json_encode($created2['data']));

		$unlinked = $this->request('POST', $path, ['name' => 'Coffee break']);
		$this->assertSame(201, $unlinked['status'], json_encode($unlinked['data']));
		$this->assertSame('Coffee break', $unlinked['data']['stop']['name']);
		$this->assertNull($unlinked['data']['place']);

		$visits = $this->request('GET', '/places/' . $first['id'] . '/visits');
		$this->assertSame(200, $visits['status']);
		$this->assertSame('2026-07-13', $visits['data'][0]['date']);

		$route = $this->request('GET', '/trips/' . $trip['id'] . '/route?day=2026-07-13');
		$this->assertSame(200, $route['status'], json_encode($route['data']));
		$this->assertGreaterThan(0, $route['data']['distanceM']);
		$this->assertNotEmpty($route['data']['segments']);

		$this->assertSame(400, $this->request('POST', $path, ['name' => 'Bad', 'date' => '2026-02-30'])['status']);
		$this->assertSame(400, $this->request('POST', $path, ['name' => 'Half', 'latitude' => 47.5])['status']);
		$this->assertSame(404, $this->request('POST', $path, ['name' => 'Foreign'], [], $this->otherUserId)['status']);

		$pinned = $this->request('POST', $path, ['name' => 'Innsbruck', 'date' => '2026-07-14', 'latitude' => 47.2692, 'longitude' => 11.4041, 'position' => 0]);
		$this->assertSame(201, $pinned['status'], json_encode($pinned['data']));
		$this->assertSame([47.2692, 11.4041, 0], [$pinned['data']['stop']['latitude'], $pinned['data']['stop']['longitude'], $pinned['data']['stop']['position']]);
		$this->assertNull($pinned['data']['place']);
	}

	/** @return array{string, list<string>} the trip id, and the ids of its stops in the order visited: one at Geysir, one at Gullfoss */
	private function tripWithTwoStops(): array {
		$trip = $this->createTrip();
		TripPhotoRows::insert($this->userId, (string)$trip['id'], 42, '2026-08-12T10:00:00', 64.3104, -20.3024);
		TripPhotoRows::insert($this->userId, (string)$trip['id'], 43, '2026-08-12T15:00:00', 64.3271, -20.1199);
		$grouped = $this->request('POST', '/trips/' . $trip['id'] . '/stops/group');
		$this->assertSame(200, $grouped['status'], json_encode($grouped['data']));
		/** @var list<array{stopId: string}> $photos */
		$photos = $grouped['data']['photos'];
		return [(string)$trip['id'], array_column($photos, 'stopId')];
	}

	/** @return array<string, mixed> */
	private function createPlace(string $name, float $latitude, float $longitude): array {
		$created = $this->request('POST', '/places', ['name' => $name, 'latitude' => $latitude, 'longitude' => $longitude]);
		$this->assertSame(201, $created['status'], json_encode($created['data']));
		/** @var array<string, mixed> */
		return $created['data'];
	}

	public function testThePlaceNearAStopIsSuggestedForItUntilTheUserDecides(): void {
		[$tripId, [$geysir, $gullfoss]] = $this->tripWithTwoStops();
		$near = $this->createPlace('Geysir', 64.3110, -20.3020);
		$this->createPlace('Reykjavik', 64.1466, -21.9426);
		$path = '/trips/' . $tripId . '/places';

		$places = $this->request('GET', $path);

		$this->assertSame(200, $places['status'], json_encode($places['data']));
		$this->assertSame([['stopId' => $geysir, 'placeId' => $near['id']]], $places['data']['suggestions']);
		$this->assertSame([$near['id']], array_column($places['data']['places'], 'id'));
		$this->assertSame(404, $this->request('GET', $path, null, [], $this->otherUserId)['status']);

		$stop = $this->request('GET', '/trips/' . $tripId)['data']['stops'][0];
		$this->request('PUT', '/stops/' . $geysir, ['placeId' => $near['id'], 'match' => 'rejected'], ['If-Match: "' . $stop['version'] . '"']);
		$this->assertSame(['places' => [], 'suggestions' => []], $this->request('GET', $path)['data']);
		$this->assertNotSame($geysir, $gullfoss);
	}

	public function testThePlacesTheStopsWereAtComeWithTheSuggestedOnesEachOnce(): void {
		[$tripId, [$geysir, $gullfoss]] = $this->tripWithTwoStops();
		$confirmed = $this->createPlace('Geysir', 64.3110, -20.3020);
		$suggested = $this->createPlace('Gullfoss', 64.3275, -20.1210);
		$stops = array_column($this->request('GET', '/trips/' . $tripId)['data']['stops'], 'version', 'id');
		$linked = $this->request('PUT', '/stops/' . $geysir, ['placeId' => $confirmed['id'], 'match' => 'confirmed'], ['If-Match: "' . $stops[$geysir] . '"']);
		$this->assertSame(200, $linked['status'], json_encode($linked['data']));

		$places = $this->request('GET', '/trips/' . $tripId . '/places')['data'];

		$this->assertSame([['stopId' => $gullfoss, 'placeId' => $suggested['id']]], $places['suggestions']);
		$this->assertEqualsCanonicalizing([$confirmed['id'], $suggested['id']], array_column($places['places'], 'id'));
	}

	public function testThePlaceIsLookedForWithinTheRadiusOfTheSettings(): void {
		[$tripId] = $this->tripWithTwoStops();
		// About 430 m north of the first stop.
		$this->createPlace('Car park', 64.3143, -20.3024);
		$path = '/trips/' . $tripId . '/places';

		$this->assertSame([], $this->request('GET', $path)['data']['suggestions']);
		$this->request('PUT', '/settings', ['matchRadiusM' => 500]);
		$this->assertCount(1, $this->request('GET', $path)['data']['suggestions']);
	}

	/** @return array{string, int} the id of a trip photo and of the file it shows */
	private function importedPhoto(): array {
		$trip = $this->createTrip();
		$fileId = $this->upload('day1-geotagged.jpg');
		$imported = $this->request('POST', '/trips/' . $trip['id'] . '/photos', ['fileIds' => [$fileId]]);
		$this->assertSame(200, $imported['status'], json_encode($imported['data']));
		return [(string)$this->request('GET', '/trips/' . $trip['id'])['data']['photos'][0]['id'], $fileId];
	}

	public function testAPhotoOfATripIsCopiedToAPlaceAndItsFileIsLeftAlone(): void {
		[$tripPhotoId, $fileId] = $this->importedPhoto();
		$place = $this->createPlace('Old Harbour', 64.15, -21.94);
		$file = $this->folder()->getFirstNodeById($fileId);
		$before = [$file?->getPath(), $file?->getMTime(), $file?->getSize()];

		$added = $this->request('POST', '/places/' . $place['id'] . '/photos/from-trip', ['tripPhotoId' => $tripPhotoId]);

		$this->assertSame(201, $added['status'], json_encode($added['data']));
		$this->assertSame([$place['id'], 0], [$added['data']['placeId'], $added['data']['position']]);
		$this->assertNotSame($fileId, $added['data']['fileId']);
		$this->assertNotNull($added['data']['fileId']);
		$file = $this->folder()->getFirstNodeById($fileId);
		$this->assertSame($before, [$file?->getPath(), $file?->getMTime(), $file?->getSize()]);
		$this->assertSame([$added['data']['id']], array_column($this->request('GET', '/places/' . $place['id'] . '/photos')['data'], 'id'));
	}

	public function testOnlyAnImageTheUserStillHasIsCopiedAndOnlyToTheirOwnPlace(): void {
		[$tripPhotoId, $fileId] = $this->importedPhoto();
		$place = $this->createPlace('Old Harbour', 64.15, -21.94);
		$path = '/places/' . $place['id'] . '/photos/from-trip';
		$trip = $this->createTrip('Notes');
		$text = TripPhotoRows::insert($this->userId, (string)$trip['id'], $this->folder()->newFile('notes.txt', 'Ring road')->getId());

		$this->assertSame(400, $this->request('POST', $path, ['tripPhotoId' => $text])['status']);
		$this->assertSame(404, $this->request('POST', $path, ['tripPhotoId' => Uuid::v7()])['status']);
		$this->assertSame(404, $this->request('POST', '/places/' . Uuid::v7() . '/photos/from-trip', ['tripPhotoId' => $tripPhotoId])['status']);
		$this->assertSame(404, $this->request('POST', $path, ['tripPhotoId' => $tripPhotoId], [], $this->otherUserId)['status']);
		$this->folder()->getFirstNodeById($fileId)?->delete();
		$this->assertSame(404, $this->request('POST', $path, ['tripPhotoId' => $tripPhotoId])['status']);
		$this->assertSame([], $this->request('GET', '/places/' . $place['id'] . '/photos')['data']);
	}

	public function testImportingAFolder(): void {
		$trip = $this->createTrip();
		$this->upload('day1-geotagged.jpg');

		$imported = $this->request('POST', '/trips/' . $trip['id'] . '/photos', ['folderId' => $this->folder()->getId()]);

		$this->assertSame(200, $imported['status'], json_encode($imported['data']));
		$this->assertSame(1, $imported['data']['added']);
		$this->assertSame('folder', $imported['data']['trip']['source']['kind']);
	}

	public function testImportErrors(): void {
		$trip = $this->createTrip();
		$path = '/trips/' . $trip['id'] . '/photos';
		$fileId = $this->upload('day1-geotagged.jpg');

		$this->assertSame(400, $this->request('POST', $path, [])['status'], 'neither files nor folder');
		$this->assertSame(400, $this->request('POST', $path, ['fileIds' => [$fileId], 'folderId' => $this->folder()->getId()])['status'], 'both');
		$this->assertSame(400, $this->request('POST', $path, ['fileIds' => range(1, TripPhotoImporter::MAX_FILES + 1)])['status']);
		$this->assertSame(404, $this->request('POST', '/trips/' . Uuid::v7() . '/photos', ['fileIds' => [$fileId]])['status']);
		$this->assertSame(404, $this->request('POST', $path, ['folderId' => $this->folder($this->otherUserId)->getId()])['status']);
		$this->assertSame(404, $this->request('POST', $path, ['fileIds' => [$fileId]], [], $this->otherUserId)['status']);
	}

	public function testHidingDeletingAndPreviewingTripPhotos(): void {
		$trip = $this->createTrip();
		$fileId = $this->upload('day1-geotagged.jpg');
		$this->request('POST', '/trips/' . $trip['id'] . '/photos', ['fileIds' => [$fileId]]);
		$photo = $this->request('GET', '/trips/' . $trip['id'])['data']['photos'][0];

		$preview = $this->binary('/trip-photos/' . $photo['id'] . '/preview?x=64&y=64');
		$this->assertSame(200, $preview['status']);
		$this->assertIsArray(getimagesizefromstring($preview['body']));
		$this->assertSame(404, $this->binary('/trip-photos/' . $photo['id'] . '/preview', $this->otherUserId)['status']);

		$hidden = $this->request('PUT', '/trip-photos/' . $photo['id'], ['hidden' => true], ['If-Match: "' . $photo['version'] . '"']);
		$this->assertSame(200, $hidden['status']);
		$this->assertTrue($hidden['data']['hidden']);
		$this->assertSame(400, $this->request('PUT', '/trip-photos/' . $photo['id'], ['fileId' => 1], ['If-Match: "' . $hidden['data']['version'] . '"'])['status']);

		$this->assertSame(200, $this->request('DELETE', '/trip-photos/' . $photo['id'])['status']);
		$this->assertSame([], $this->request('GET', '/trips/' . $trip['id'])['data']['photos']);
		$this->assertTrue(Server::get(IRootFolder::class)->getUserFolder($this->userId)->nodeExists('Iceland/day1-geotagged.jpg'), 'the file stays');
	}

	public function testPreviewOfDeletedFileIs404(): void {
		$trip = $this->createTrip();
		$fileId = $this->upload('day1-geotagged.jpg');
		$this->request('POST', '/trips/' . $trip['id'] . '/photos', ['fileIds' => [$fileId]]);
		$photo = $this->request('GET', '/trips/' . $trip['id'])['data']['photos'][0];

		$this->folder()->get('day1-geotagged.jpg')->delete();

		$this->assertSame(404, $this->binary('/trip-photos/' . $photo['id'] . '/preview')['status']);
		$this->assertSame(200, $this->request('GET', '/trips/' . $trip['id'])['status'], 'the trip still opens');
	}

	public function testRefreshingPhotoMetadataUpdatesChangedFacts(): void {
		$trip = $this->createTrip();
		$fileId = $this->upload('day1-geotagged.jpg');
		// Simulate an older import row whose timestamp/location differed from the file's real EXIF.
		$photoId = TripPhotoRows::insert($this->userId, $trip['id'], $fileId, '2020-01-01T00:00:00', null, null);

		$refreshed = $this->request('POST', '/trips/' . $trip['id'] . '/photos/refresh');
		$this->assertSame(200, $refreshed['status'], json_encode($refreshed['data']));
		$this->assertSame(1, $refreshed['data']['updated']);
		$this->assertSame(0, $refreshed['data']['unchanged']);
		$this->assertSame(0, $refreshed['data']['missing']);
		$this->assertSame($photoId, $refreshed['data']['trip']['photos'][0]['id']);
		$this->assertSame('2026-08-12T23:59:00', $refreshed['data']['trip']['photos'][0]['takenAt']);
		$this->assertNotNull($refreshed['data']['trip']['photos'][0]['latitude']);

		$again = $this->request('POST', '/trips/' . $trip['id'] . '/photos/refresh');
		$this->assertSame(200, $again['status']);
		$this->assertSame(0, $again['data']['updated']);
		$this->assertSame(1, $again['data']['unchanged']);

		$this->assertSame(404, $this->request('POST', '/trips/' . $trip['id'] . '/photos/refresh', null, [], $this->otherUserId)['status']);
	}

	public function testImportingGpxWaypointsCreatesOrderedStops(): void {
		$trip = $this->createTrip('Alps GPX');
		$xml = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<gpx version="1.1" xmlns="http://www.topografix.com/GPX/1/1">
  <wpt lat="47.8095" lon="13.0550">
    <name>Salzburg</name>
    <desc>Historic centre</desc>
    <time>2026-09-01T08:00:00Z</time>
  </wpt>
  <wpt lat="47.2692" lon="11.4041">
    <name>Innsbruck</name>
    <time>2026-09-01T14:00:00Z</time>
  </wpt>
</gpx>
XML;

		$imported = $this->request('POST', '/trips/' . $trip['id'] . '/gpx', ['xml' => $xml]);
		$this->assertSame(200, $imported['status'], json_encode($imported['data']));
		$this->assertSame(2, $imported['data']['added']);
		$stops = $imported['data']['trip']['stops'];
		$this->assertCount(2, $stops);
		$this->assertSame(['Salzburg', 'Innsbruck'], array_column($stops, 'name'));
		$this->assertSame([0, 1], array_column($stops, 'position'));
		$this->assertSame('Historic centre', $stops[0]['note']);

		$this->assertSame(400, $this->request('POST', '/trips/' . $trip['id'] . '/gpx', ['xml' => '<not-gpx/>'])['status']);
		$this->assertSame(404, $this->request('POST', '/trips/' . $trip['id'] . '/gpx', ['xml' => $xml], [], $this->otherUserId)['status']);

		// Re-importing with one duplicate (same day, same name, ~11 m), one revisit on a
		// different day (not a duplicate), and one brand-new stop.
		$secondXml = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<gpx version="1.1" xmlns="http://www.topografix.com/GPX/1/1">
  <wpt lat="47.8096" lon="13.0550">
    <name>Salzburg</name>
    <time>2026-09-01T09:00:00Z</time>
  </wpt>
  <wpt lat="47.8095" lon="13.0550">
    <name>Salzburg</name>
    <time>2026-09-02T10:00:00Z</time>
  </wpt>
  <wpt lat="47.5622" lon="13.6493">
    <name>Hallstatt</name>
    <time>2026-09-01T16:00:00Z</time>
  </wpt>
</gpx>
XML;

		$preview = $this->request('POST', '/trips/' . $trip['id'] . '/gpx/preview', ['xml' => $secondXml]);
		$this->assertSame(200, $preview['status'], json_encode($preview['data']));
		$this->assertSame(['total' => 3, 'duplicateCount' => 1], $preview['data']);
		// Preview must not write anything.
		$this->assertCount(2, $this->request('GET', '/trips/' . $trip['id'])['data']['stops']);
		$this->assertSame(400, $this->request('POST', '/trips/' . $trip['id'] . '/gpx/preview', ['xml' => '<not-gpx/>'])['status']);
		$this->assertSame(404, $this->request('POST', '/trips/' . $trip['id'] . '/gpx/preview', ['xml' => $secondXml], [], $this->otherUserId)['status']);

		// skipDuplicates=true adds only the two non-duplicate stops (Salzburg day 2 + Hallstatt day 1).
		$onlyNew = $this->request('POST', '/trips/' . $trip['id'] . '/gpx', ['xml' => $secondXml, 'skipDuplicates' => true]);
		$this->assertSame(200, $onlyNew['status'], json_encode($onlyNew['data']));
		$this->assertSame(2, $onlyNew['data']['added']);
		$this->assertCount(4, $onlyNew['data']['trip']['stops']);

		// Repeating with skipDuplicates=true now skips all 3 without adding anything.
		$noneNew = $this->request('POST', '/trips/' . $trip['id'] . '/gpx', ['xml' => $secondXml, 'skipDuplicates' => true]);
		$this->assertSame(200, $noneNew['status'], json_encode($noneNew['data']));
		$this->assertSame(0, $noneNew['data']['added']);
		$this->assertCount(4, $noneNew['data']['trip']['stops']);

		// Importing without skipDuplicates still allows adding all stops when the user chooses to.
		$addAll = $this->request('POST', '/trips/' . $trip['id'] . '/gpx', ['xml' => $secondXml, 'skipDuplicates' => false]);
		$this->assertSame(200, $addAll['status'], json_encode($addAll['data']));
		$this->assertSame(3, $addAll['data']['added']);
		$this->assertCount(7, $addAll['data']['trip']['stops']);
	}

	public function testGpxPreviewStillDetectsDuplicatesAfterPhotosAreAddedToStops(): void {
		$trip = $this->createTrip('Photo Stop GPX');
		// Stop 1 sits ~55.6 m south of day1-geotagged.jpg (64.1355, -21.8954, 2026-08-12).
		// Stop 2 shares day2-geotagged.jpg's spot (63.5321, -19.5114) but on a different day (2026-08-14 vs 2026-08-13).
		$gpx = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<gpx version="1.1" xmlns="http://www.topografix.com/GPX/1/1">
  <wpt lat="64.1350" lon="-21.8954">
    <name>Reykjavik</name>
    <time>2026-08-12T10:00:00Z</time>
  </wpt>
  <wpt lat="63.5321" lon="-19.5114">
    <name>Vik</name>
    <time>2026-08-14T10:00:00Z</time>
  </wpt>
</gpx>
XML;
		$imported = $this->request('POST', '/trips/' . $trip['id'] . '/gpx', ['xml' => $gpx]);
		$this->assertSame(200, $imported['status'], json_encode($imported['data']));
		$stops = $imported['data']['trip']['stops'];
		$this->assertCount(2, $stops);

		$file1 = $this->upload('day1-geotagged.jpg');
		$file2 = $this->upload('day2-geotagged.jpg');
		$this->assertSame(200, $this->request('POST', '/trips/' . $trip['id'] . '/photos', ['fileIds' => [$file1], 'stopId' => $stops[0]['id']])['status']);
		$this->assertSame(200, $this->request('POST', '/trips/' . $trip['id'] . '/photos', ['fileIds' => [$file2], 'stopId' => $stops[1]['id']])['status']);

		// Repeating the original GPX must still recognise both stops despite the attached photos.
		$preview = $this->request('POST', '/trips/' . $trip['id'] . '/gpx/preview', ['xml' => $gpx]);
		$this->assertSame(200, $preview['status'], json_encode($preview['data']));
		$this->assertSame(['total' => 2, 'duplicateCount' => 2], $preview['data']);

		// A GPX matching the photo's own coordinates and day must also count as duplicate.
		$photoGpx = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<gpx version="1.1" xmlns="http://www.topografix.com/GPX/1/1">
  <wpt lat="64.1355" lon="-21.8954">
    <name>Reykjavik</name>
    <time>2026-08-12T23:59:00Z</time>
  </wpt>
</gpx>
XML;
		$photoPreview = $this->request('POST', '/trips/' . $trip['id'] . '/gpx/preview', ['xml' => $photoGpx]);
		$this->assertSame(200, $photoPreview['status'], json_encode($photoPreview['data']));
		$this->assertSame(['total' => 1, 'duplicateCount' => 1], $photoPreview['data']);
	}

	public function testOverviewMapReturnsLocatedStopsPerTrip(): void {
		$planned = $this->createTrip('Alps Overview');
		$this->request('POST', '/trips/' . $planned['id'] . '/stops', [
			'name' => 'Salzburg',
			'date' => '2026-09-01',
			'latitude' => 47.8095,
			'longitude' => 13.055,
			'position' => 0,
		]);
		$this->request('POST', '/trips/' . $planned['id'] . '/stops', [
			'name' => 'Innsbruck',
			'date' => '2026-09-02',
			'latitude' => 47.2692,
			'longitude' => 11.4041,
			'position' => 0,
		]);
		// Empty trip without located stops should be omitted.
		$this->createTrip('Undated Draft');

		$response = $this->request('GET', '/trips/map');
		$this->assertSame(200, $response['status'], json_encode($response['data']));
		$this->assertCount(1, $response['data']);
		$this->assertSame($planned['id'], $response['data'][0]['tripId']);
		$this->assertSame(['Salzburg', 'Innsbruck'], array_column($response['data'][0]['points'], 'name'));
		$this->assertSame([], $this->request('GET', '/trips/map', null, [], $this->otherUserId)['data']);
	}
}
