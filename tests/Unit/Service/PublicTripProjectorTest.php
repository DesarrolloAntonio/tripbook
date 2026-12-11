<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Unit\Service;

use OCA\Tripbook\Db\Place;
use OCA\Tripbook\Db\Stop;
use OCA\Tripbook\Db\Trip;
use OCA\Tripbook\Db\TripPhoto;
use OCA\Tripbook\Db\TripShare;
use OCA\Tripbook\Service\PublicTripProjector;
use OCA\Tripbook\Service\StopPositions;
use PHPUnit\Framework\TestCase;

final class PublicTripProjectorTest extends TestCase {
	private function trip(): Trip {
		$trip = new Trip();
		$trip->id = 't1';
		$trip->name = 'Alps Road Trip';
		$trip->startDate = '2026-08-12';
		$trip->endDate = '2026-08-14';
		$trip->notes = 'Private diary';
		$trip->dayNotes = ['2026-08-12' => 'Departure from home'];
		$trip->coverPhotoId = 'p-visible';
		return $trip;
	}

	private function share(): TripShare {
		$share = new TripShare();
		$share->tripId = 't1';
		$share->userId = 'alice';
		$share->token = 'deadbeef0123456789abcdef01234567';
		return $share;
	}

	private function photo(string $id, ?string $stopId, ?string $takenAt, ?float $lat, ?float $lon, bool $hidden = false): TripPhoto {
		$photo = new TripPhoto();
		$photo->id = $id;
		$photo->tripId = 't1';
		$photo->fileId = 100;
		$photo->stopId = $stopId;
		$photo->takenAt = $takenAt;
		$photo->latitude = $lat;
		$photo->longitude = $lon;
		$photo->hidden = $hidden;
		return $photo;
	}

	private function stop(string $id, ?string $name, ?float $lat = null, ?float $lon = null, ?string $note = null, ?string $date = null): Stop {
		$stop = new Stop();
		$stop->id = $id;
		$stop->tripId = 't1';
		$stop->name = $name;
		$stop->latitude = $lat;
		$stop->longitude = $lon;
		$stop->note = $note;
		$stop->date = $date;
		return $stop;
	}

	public function testExcludesHomeNearStopsAndPhotosAndHiddenPhotos(): void {
		$home = [40.4168, -3.7038];
		$nearHomePhoto = $this->photo('p-home', 's-home', '2026-08-12T08:00:00', 40.4170, -3.7040);
		$unlocatedAtHomeStop = $this->photo('p-home-nogps', 's-home', '2026-08-12T08:05:00', null, null);
		$farPhoto = $this->photo('p-visible', 's-far', '2026-08-12T14:00:00', 47.8095, 13.0550);
		$hiddenPhoto = $this->photo('p-hidden', 's-far', '2026-08-12T14:05:00', 47.8095, 13.0550, hidden: true);
		$homeStop = $this->stop('s-home', 'Home Street', 40.4169, -3.7039, 'Left early');
		$photoOnlyHomeStop = $this->stop('s-home-photos', 'My Neighbourhood');
		$photoOnlyHomePhoto = $this->photo('p-neighbourhood', 's-home-photos', '2026-08-12T08:15:00', 40.4172, -3.7035);
		$farStop = $this->stop('s-far', 'Salzburg', 47.8095, 13.0550, 'Old town');
		$homePlace = new Place();
		$homePlace->id = 'pl-home';
		$homePlace->name = 'My House';
		$homePlace->latitude = 40.4168;
		$homePlace->longitude = -3.7038;
		$placeLinkedHomeStop = $this->stop('s-place-home', 'Confirmed Home');
		$placeLinkedHomeStop->placeId = 'pl-home';
		$placeLinkedHomeStop->match = Stop::MATCH_CONFIRMED;

		$rawPhotos = [$nearHomePhoto, $unlocatedAtHomeStop, $photoOnlyHomePhoto, $farPhoto, $hiddenPhoto];
		$rawStops = [$homeStop, $photoOnlyHomeStop, $placeLinkedHomeStop, $farStop];
		$clean = PublicTripProjector::sanitize($rawPhotos, $rawStops, [$homePlace], $home);

		$this->assertSame(['p-visible'], array_map(static fn (TripPhoto $p): string => $p->id, $clean['photos']));
		$this->assertSame(['s-far'], array_map(static fn (Stop $s): string => $s->id, $clean['stops']));
		$this->assertSame(47.8095, $clean['photos'][0]->latitude);
		$this->assertSame(47.8095, $clean['stops'][0]->latitude);
		$this->assertNull($clean['places'][0]->latitude);

		// End-to-end projection omits home stop names, notes and photos completely.
		$share = $this->share();
		$share->showNotes = true;
		$positions = StopPositions::of($clean['photos'], null, $clean['stops'], $clean['places']);
		$projected = PublicTripProjector::project($share, $this->trip(), $clean['photos'], $rawPhotos, $clean['stops'], $clean['places'], $positions, null);
		$this->assertSame(['s-far'], array_column($projected['stops'], 'id'));
		$this->assertSame(['p-visible'], array_column($projected['photos'], 'id'));
	}

	public function testEnforcesVisibilityTogglesServerSide(): void {
		$trip = $this->trip();
		$share = $this->share();
		$share->showMap = false;
		$share->showNotes = false;
		$share->showPhotos = false;
		$share->showFigures = true;
		$share->showDays = true;

		$photo = $this->photo('p-visible', 's1', '2026-08-12T10:00:00', 47.8095, 13.0550);
		$stop = $this->stop('s1', 'Salzburg', 47.8095, 13.0550, 'Secret note', '2026-08-12');
		$clean = PublicTripProjector::sanitize([$photo], [$stop], [], null);
		$positions = StopPositions::of($clean['photos'], null, $clean['stops'], []);
		$route = ['distanceM' => 0, 'segments' => [], 'legs' => []];

		$projected = PublicTripProjector::project($share, $trip, $clean['photos'], [$photo], $clean['stops'], [], $positions, $route);

		$this->assertNull($projected['notes']);
		$this->assertNull($projected['dayNotes']);
		$this->assertNull($projected['coverPhotoId']);
		$this->assertNull($projected['route']);
		$this->assertSame([], $projected['photos']);
		$this->assertSame([
			[
				'id' => 's1',
				'name' => 'Salzburg',
				'placeName' => null,
				'note' => null,
				'date' => '2026-08-12',
				'latitude' => null,
				'longitude' => null,
				'position' => 0,
			],
		], $projected['stops']);
		$this->assertSame(['days' => 3, 'stops' => 1, 'photos' => 1, 'distanceM' => null], $projected['figures']);
	}

	public function testHidesStopsAndPhotosWhenBothDaysAndMapAreDisabled(): void {
		$trip = $this->trip();
		$share = $this->share();
		$share->showMap = false;
		$share->showDays = false;
		$share->showFigures = false;
		$share->showNotes = true;
		$share->showPhotos = true;

		$photo = $this->photo('p-visible', 's1', '2026-08-12T10:00:00', 47.8095, 13.0550);
		$stop = $this->stop('s1', 'Salzburg', 47.8095, 13.0550, 'Note');
		$clean = PublicTripProjector::sanitize([$photo], [$stop], [], null);

		$projected = PublicTripProjector::project($share, $trip, $clean['photos'], [$photo], $clean['stops'], [], [], null);

		$this->assertNull($projected['figures']);
		$this->assertNull($projected['dayNotes']);
		$this->assertSame('Private diary', $projected['notes']);
		$this->assertSame('p-visible', $projected['coverPhotoId']);
		$this->assertSame([], $projected['stops']);
		$this->assertSame([], $projected['photos']);
	}

	public function testPhotoStopsKeepDerivedDatesCoordsAndOrderWhenPhotosHiddenAndManualStopsStayLocated(): void {
		$trip = $this->trip();
		$share = $this->share();
		$share->showPhotos = false;
		$share->showMap = true;
		$share->showDays = true;
		$share->showFigures = true;

		// Photo-backed stop has null date/lat/lon/position in DB; manual stop has its own date/lat/lon and no photos.
		$photo1 = $this->photo('p1', 's-photo', '2026-08-12T10:00:00', 47.8095, 13.0550);
		$photo2 = $this->photo('p2', 's-photo', '2026-08-12T10:15:00', 47.8105, 13.0570);
		$photoStop = $this->stop('s-photo', 'Salzburg');
		$manualStop = $this->stop('s-manual', 'Munich', 48.1351, 11.5820, 'Final stop', '2026-08-14');

		$clean = PublicTripProjector::sanitize([$photo1, $photo2], [$photoStop, $manualStop], [], null);
		$positions = StopPositions::of($clean['photos'], null, $clean['stops'], []);
		$route = ['distanceM' => 144_000, 'segments' => [], 'legs' => []];

		$projected = PublicTripProjector::project($share, $trip, $clean['photos'], [$photo1, $photo2], $clean['stops'], [], $positions, $route);

		$this->assertSame([], $projected['photos']);
		$this->assertCount(2, $projected['stops']);
		$this->assertSame('s-photo', $projected['stops'][0]['id']);
		$this->assertSame('2026-08-12', $projected['stops'][0]['date']);
		$this->assertEqualsWithDelta(47.8095, (float)$projected['stops'][0]['latitude'], 0.0001);
		$this->assertEqualsWithDelta(13.0550, (float)$projected['stops'][0]['longitude'], 0.0001);
		$this->assertSame(0, $projected['stops'][0]['position']);

		$this->assertSame('s-manual', $projected['stops'][1]['id']);
		$this->assertSame('2026-08-14', $projected['stops'][1]['date']);
		$this->assertSame(48.1351, $projected['stops'][1]['latitude']);
		$this->assertSame(11.5820, $projected['stops'][1]['longitude']);
		$this->assertSame(0, $projected['stops'][1]['position']);
	}

	public function testStripsHomeNearWaypointsFromPublicStopPositionsEvenWhenPhotosAreHidden(): void {
		$home = [40.4168, -3.7038];
		$nearHome = $this->photo('p-home', 's1', '2026-08-12T09:00:00', 40.4170, -3.7040);
		$away1 = $this->photo('p-away-1', 's1', '2026-08-12T10:00:00', 40.4500, -3.6900);
		$away2 = $this->photo('p-away-2', 's1', '2026-08-12T10:30:00', 40.4600, -3.6800);
		$hiddenAway = $this->photo('p-hidden', 's1', '2026-08-12T10:15:00', 40.4550, -3.6850, hidden: true);

		$clean = PublicTripProjector::sanitize([$nearHome, $away1, $hiddenAway, $away2], [$this->stop('s1', 'Walk')], [], $home);
		$positions = StopPositions::of($clean['photos'], null, $clean['stops'], []);

		$this->assertCount(1, $positions);
		$this->assertSame(40.4500, $positions[0]->latitude);
		$this->assertSame(-3.6900, $positions[0]->longitude);
		$this->assertSame([[40.4500, -3.6900], [40.4600, -3.6800]], $positions[0]->waypoints);
	}
}
