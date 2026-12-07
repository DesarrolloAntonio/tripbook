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

	public function testStripsHomeCoordinatesAndExcludesHiddenPhotos(): void {
		$home = [40.4168, -3.7038];
		$nearHomePhoto = $this->photo('p-home', 's-home', '2026-08-12T08:00:00', 40.4170, -3.7040);
		$farPhoto = $this->photo('p-visible', 's-far', '2026-08-12T14:00:00', 47.8095, 13.0550);
		$hiddenPhoto = $this->photo('p-hidden', 's-far', '2026-08-12T14:05:00', 47.8095, 13.0550, hidden: true);
		$homeStop = $this->stop('s-home', 'Home', 40.4169, -3.7039, 'Left early');
		$farStop = $this->stop('s-far', 'Salzburg', 47.8095, 13.0550, 'Old town');
		$homePlace = new Place();
		$homePlace->id = 'pl-home';
		$homePlace->name = 'My House';
		$homePlace->latitude = 40.4168;
		$homePlace->longitude = -3.7038;

		$clean = PublicTripProjector::sanitize([$nearHomePhoto, $farPhoto, $hiddenPhoto], [$homeStop, $farStop], [$homePlace], $home);

		$this->assertCount(2, $clean['photos'], 'hidden photo is excluded');
		$this->assertNull($clean['photos'][0]->latitude);
		$this->assertNull($clean['photos'][0]->longitude);
		$this->assertSame(47.8095, $clean['photos'][1]->latitude);
		$this->assertNull($clean['stops'][0]->latitude);
		$this->assertSame(47.8095, $clean['stops'][1]->latitude);
		$this->assertNull($clean['places'][0]->latitude);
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
				'position' => null,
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
}
