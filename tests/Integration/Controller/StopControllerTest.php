<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Integration\Controller;

use OCA\Tripbook\Sync\Uuid;
use OCA\Tripbook\Tests\Integration\TripPhotoRows;

final class StopControllerTest extends OcsHttpTestCase {
	private const array GEYSIR = [64.3104, -20.3024];
	private const array GULLFOSS = [64.3271, -20.1199];

	private string $tripId;

	#[\Override]
	protected function setUp(): void {
		parent::setUp();
		$this->tripId = $this->createTrip();
	}

	private function createTrip(?string $user = null): string {
		$created = $this->request('POST', '/trips', ['name' => 'Iceland'], [], $user);
		$this->assertSame(201, $created['status'], json_encode($created['data']));
		return (string)$created['data']['id'];
	}

	/** @param array{float, float} $position */
	private function photoAt(array $position, string $takenAt, ?string $tripId = null): string {
		return TripPhotoRows::insert($this->userId, $tripId ?? $this->tripId, random_int(1, PHP_INT_MAX), $takenAt, $position[0], $position[1]);
	}

	/**
	 * Groups the photos of the trip and answers it.
	 *
	 * @return array<string, mixed>
	 */
	private function grouped(?string $tripId = null): array {
		$grouped = $this->request('POST', '/trips/' . ($tripId ?? $this->tripId) . '/stops/group');
		$this->assertSame(200, $grouped['status'], json_encode($grouped['data']));
		/** @var array<string, mixed> */
		return $grouped['data'];
	}

	/**
	 * @param array<string, mixed> $trip
	 * @return array<string, ?string> stop id by photo id
	 */
	private static function stopsByPhoto(array $trip): array {
		return array_column($trip['photos'], 'stopId', 'id');
	}

	public function testAStopIsRenamedWithItsVersionAndDeleted(): void {
		$photo = $this->photoAt(self::GEYSIR, '2026-08-12T10:00:00');
		$stop = $this->grouped()['stops'][0];
		$path = '/stops/' . $stop['id'];

		$this->assertSame(428, $this->request('PUT', $path, ['name' => 'Geysir'])['status']);
		$renamed = $this->request('PUT', $path, ['name' => ' Geysir '], ['If-Match: "' . $stop['version'] . '"']);
		$this->assertSame(200, $renamed['status'], json_encode($renamed['data']));
		$this->assertSame('Geysir', $renamed['data']['name']);
		$this->assertSame(400, $this->request('PUT', $path, ['name' => ''], ['If-Match: "' . $renamed['data']['version'] . '"'])['status']);
		$this->assertSame(404, $this->request('PUT', $path, ['name' => 'x'], ['If-Match: "1"'], $this->otherUserId)['status']);

		$this->assertSame(200, $this->request('DELETE', $path)['status']);
		$this->assertSame(404, $this->request('DELETE', $path)['status']);
		$trip = $this->request('GET', '/trips/' . $this->tripId)['data'];
		$this->assertSame([], $trip['stops']);
		$this->assertSame([$photo => null], self::stopsByPhoto($trip));
	}

	public function testAPhotoIsMovedToAnotherStopOfItsTrip(): void {
		$this->photoAt(self::GEYSIR, '2026-08-12T10:00:00');
		$this->photoAt(self::GULLFOSS, '2026-08-12T12:00:00');
		$trip = $this->grouped();
		[$first, $second] = $trip['photos'];

		$moved = $this->request('PUT', '/trip-photos/' . $second['id'], ['stopId' => $first['stopId']], ['If-Match: "' . $second['version'] . '"']);

		$this->assertSame(200, $moved['status'], json_encode($moved['data']));
		$this->assertSame($first['stopId'], $moved['data']['stopId']);
	}

	public function testMergingMovesThePhotosAndDeletesTheStop(): void {
		$atGeysir = $this->photoAt(self::GEYSIR, '2026-08-12T10:00:00');
		$atGullfoss = $this->photoAt(self::GULLFOSS, '2026-08-12T12:00:00');
		$stops = self::stopsByPhoto($this->grouped());

		$merged = $this->request('POST', '/stops/' . $stops[$atGullfoss] . '/merge', ['intoId' => $stops[$atGeysir]]);

		$this->assertSame(200, $merged['status'], json_encode($merged['data']));
		$this->assertSame([$stops[$atGeysir]], array_column($merged['data']['stops'], 'id'));
		$this->assertSame([$atGeysir => $stops[$atGeysir], $atGullfoss => $stops[$atGeysir]], self::stopsByPhoto($merged['data']));
		$this->assertSame($merged['data']['version'], $merged['data']['photos'][1]['version'], 'one version for the photos moved and the trip');
	}

	public function testMergingIsRefusedOutsideTheTripAndForUnknownStops(): void {
		$here = $this->photoAt(self::GEYSIR, '2026-08-12T10:00:00');
		$stop = self::stopsByPhoto($this->grouped())[$here];
		$otherTrip = $this->createTrip();
		$there = $this->photoAt(self::GULLFOSS, '2026-08-12T12:00:00', $otherTrip);
		$stopElsewhere = self::stopsByPhoto($this->grouped($otherTrip))[$there];
		$path = '/stops/' . $stop . '/merge';

		$this->assertSame(400, $this->request('POST', $path, ['intoId' => $stopElsewhere])['status']);
		$this->assertSame(400, $this->request('POST', $path, ['intoId' => $stop])['status'], 'into itself');
		$this->assertSame(404, $this->request('POST', $path, ['intoId' => '01a23c46-e584-73dd-a756-17d9fd8b4787'])['status']);
		$this->assertSame(404, $this->request('POST', $path, ['intoId' => $stop], [], $this->otherUserId)['status']);
		$this->assertSame([$here => $stop], self::stopsByPhoto($this->request('GET', '/trips/' . $this->tripId)['data']));
	}

	public function testSplittingStartsANewStopFromAPhotoOn(): void {
		$first = $this->photoAt(self::GEYSIR, '2026-08-12T10:00:00');
		$second = $this->photoAt(self::GEYSIR, '2026-08-12T10:10:00');
		$third = $this->photoAt(self::GEYSIR, '2026-08-12T10:20:00');
		$stop = self::stopsByPhoto($this->grouped())[$first];

		$split = $this->request('POST', '/stops/' . $stop . '/split', ['fromPhotoId' => $second]);

		$this->assertSame(200, $split['status'], json_encode($split['data']));
		$this->assertCount(2, $split['data']['stops']);
		$stops = self::stopsByPhoto($split['data']);
		$this->assertSame($stop, $stops[$first]);
		$this->assertNotSame($stop, $stops[$second]);
		$this->assertSame($stops[$second], $stops[$third]);
	}

	public function testSplittingIsRefusedAtTheFirstPhotoAndForPhotosOfOtherStops(): void {
		$first = $this->photoAt(self::GEYSIR, '2026-08-12T10:00:00');
		$elsewhere = $this->photoAt(self::GULLFOSS, '2026-08-12T12:00:00');
		$stop = self::stopsByPhoto($this->grouped())[$first];
		$path = '/stops/' . $stop . '/split';

		$this->assertSame(400, $this->request('POST', $path, ['fromPhotoId' => $first])['status'], 'nothing before it');
		$this->assertSame(400, $this->request('POST', $path, ['fromPhotoId' => $elsewhere])['status']);
		$this->assertSame(404, $this->request('POST', $path, ['fromPhotoId' => $first], [], $this->otherUserId)['status']);
		$this->assertCount(2, $this->request('GET', '/trips/' . $this->tripId)['data']['stops']);
	}

	/** @return array<string, mixed> */
	private function createPlace(string $name = 'Geysir'): array {
		$created = $this->request('POST', '/places', ['name' => $name]);
		$this->assertSame(201, $created['status'], json_encode($created['data']));
		/** @var array<string, mixed> */
		return $created['data'];
	}

	public function testConfirmingThePlaceOfAStopLinksThemAndMarksThePlaceAsVisited(): void {
		$this->photoAt(self::GEYSIR, '2026-08-12T10:00:00');
		$stop = $this->grouped()['stops'][0];
		$place = $this->createPlace();
		$this->assertSame('planned', $place['status']);

		$confirmed = $this->request('POST', '/stops/' . $stop['id'] . '/place', ['placeId' => $place['id']]);

		$this->assertSame(200, $confirmed['status'], json_encode($confirmed['data']));
		$this->assertSame([$place['id'], 'confirmed'], [$confirmed['data']['stop']['placeId'], $confirmed['data']['stop']['match']]);
		$this->assertSame('visited', $confirmed['data']['place']['status']);
		$this->assertSame($confirmed['data']['place'], $this->request('GET', '/places/' . $place['id'])['data']);
	}

	public function testConfirmingAPlaceAlreadyVisitedLeavesItAsItWas(): void {
		$this->photoAt(self::GEYSIR, '2026-08-12T10:00:00');
		$stop = $this->grouped()['stops'][0];
		$place = $this->request('POST', '/places', ['name' => 'Geysir', 'status' => 'visited'])['data'];

		$confirmed = $this->request('POST', '/stops/' . $stop['id'] . '/place', ['placeId' => $place['id']]);

		$this->assertSame(200, $confirmed['status'], json_encode($confirmed['data']));
		$this->assertSame($place['version'], $confirmed['data']['place']['version']);
		$this->assertSame('confirmed', $confirmed['data']['stop']['match']);
	}

	public function testConfirmingIsRefusedForUnknownStopsAndPlacesAndChangesNothing(): void {
		$this->photoAt(self::GEYSIR, '2026-08-12T10:00:00');
		$stop = $this->grouped()['stops'][0];
		$place = $this->createPlace();
		$gone = $this->createPlace('Gone');
		$this->request('DELETE', '/places/' . $gone['id']);

		$this->assertSame(404, $this->request('POST', '/stops/' . Uuid::v7() . '/place', ['placeId' => $place['id']])['status']);
		$this->assertSame(404, $this->request('POST', '/stops/' . $stop['id'] . '/place', ['placeId' => $gone['id']])['status']);
		$this->assertSame(404, $this->request('POST', '/stops/' . $stop['id'] . '/place', ['placeId' => $place['id']], [], $this->otherUserId)['status']);
		$this->assertNull($this->request('GET', '/trips/' . $this->tripId)['data']['stops'][0]['placeId']);
		$this->assertSame('planned', $this->request('GET', '/places/' . $place['id'])['data']['status']);
	}

	public function testAPlaceTellsTheTripsItWasVisitedInTheLatestFirst(): void {
		$place = $this->createPlace();
		$this->photoAt(self::GEYSIR, '2026-08-12T10:00:00');
		$first = $this->grouped()['stops'][0];
		$later = $this->createTrip();
		$this->photoAt(self::GEYSIR, '2027-06-01T09:00:00', $later);
		$second = $this->grouped($later)['stops'][0];
		$this->request('POST', '/stops/' . $first['id'] . '/place', ['placeId' => $place['id']]);
		$this->request('POST', '/stops/' . $second['id'] . '/place', ['placeId' => $place['id']]);
		$path = '/places/' . $place['id'] . '/visits';

		$visits = $this->request('GET', $path);

		$this->assertSame(200, $visits['status'], json_encode($visits['data']));
		$this->assertSame([
			['tripId' => $later, 'tripName' => 'Iceland', 'stopId' => $second['id'], 'date' => '2027-06-01'],
			['tripId' => $this->tripId, 'tripName' => 'Iceland', 'stopId' => $first['id'], 'date' => '2026-08-12'],
		], $visits['data']);
		$this->assertSame(404, $this->request('GET', $path, null, [], $this->otherUserId)['status']);
	}

	public function testARejectedPlaceOrADeletedTripIsNoVisit(): void {
		$place = $this->createPlace();
		$this->photoAt(self::GEYSIR, '2026-08-12T10:00:00');
		$stop = $this->grouped()['stops'][0];
		$path = '/places/' . $place['id'] . '/visits';
		$this->request('PUT', '/stops/' . $stop['id'], ['placeId' => $place['id'], 'match' => 'rejected'], ['If-Match: "' . $stop['version'] . '"']);
		$this->assertSame([], $this->request('GET', $path)['data']);

		$this->request('POST', '/stops/' . $stop['id'] . '/place', ['placeId' => $place['id']]);
		$this->assertCount(1, $this->request('GET', $path)['data']);
		$this->request('DELETE', '/trips/' . $this->tripId);
		$this->assertSame([], $this->request('GET', $path)['data']);
	}
}
