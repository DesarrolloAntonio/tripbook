<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Unit\Service;

use OCA\Tripbook\Db\Stop;
use OCA\Tripbook\Db\TripPhoto;
use OCA\Tripbook\Service\StopVisits;
use PHPUnit\Framework\TestCase;

final class StopVisitsDuplicateTest extends TestCase {
	public function testMatchesSameDaySameNameWithin25Metres(): void {
		$existing = [
			['day' => '2026-09-01', 'normName' => 'cafe central', 'latitude' => 47.8095, 'longitude' => 13.0550],
		];

		// Exact same point, different case, accents and extra whitespace (~0 m).
		$this->assertTrue(StopVisits::isDuplicateWaypoint([
			'name' => '  Café   Central ',
			'latitude' => 47.8095,
			'longitude' => 13.0550,
			'date' => '2026-09-01',
			'note' => null,
		], $existing));

		// ~11 m north: still within 25 m.
		$this->assertTrue(StopVisits::isDuplicateWaypoint([
			'name' => 'Cafe Central',
			'latitude' => 47.8096,
			'longitude' => 13.0550,
			'date' => '2026-09-01',
			'note' => null,
		], $existing));
	}

	public function testDoesNotTreatSameSpotOnDifferentDayAsDuplicate(): void {
		$existing = [
			['day' => '2026-09-01', 'normName' => 'salzburg', 'latitude' => 47.8095, 'longitude' => 13.0550],
		];

		$this->assertFalse(StopVisits::isDuplicateWaypoint([
			'name' => 'Salzburg',
			'latitude' => 47.8095,
			'longitude' => 13.0550,
			'date' => '2026-09-02',
			'note' => null,
		], $existing));
	}

	public function testRequiresBothSameNameAndDistanceUnder25Metres(): void {
		$existing = [
			['day' => '2026-09-01', 'normName' => 'salzburg', 'latitude' => 47.8095, 'longitude' => 13.0550],
		];

		// Same day, same name, ~33 m away (>= 25 m).
		$this->assertFalse(StopVisits::isDuplicateWaypoint([
			'name' => 'Salzburg',
			'latitude' => 47.8098,
			'longitude' => 13.0550,
			'date' => '2026-09-01',
			'note' => null,
		], $existing));

		// Same day, exact same spot, different name.
		$this->assertFalse(StopVisits::isDuplicateWaypoint([
			'name' => 'Mozartplatz',
			'latitude' => 47.8095,
			'longitude' => 13.0550,
			'date' => '2026-09-01',
			'note' => null,
		], $existing));
	}

	public function testUndatedWaypointsMatchUndatedStopsOnly(): void {
		$existing = [
			['day' => null, 'normName' => 'gullfoss', 'latitude' => 64.3271, 'longitude' => -20.1199],
		];

		$this->assertTrue(StopVisits::isDuplicateWaypoint([
			'name' => 'Gullfoss',
			'latitude' => 64.3271,
			'longitude' => -20.1199,
			'date' => null,
			'note' => null,
		], $existing));

		$this->assertFalse(StopVisits::isDuplicateWaypoint([
			'name' => 'Gullfoss',
			'latitude' => 64.3271,
			'longitude' => -20.1199,
			'date' => '2026-09-01',
			'note' => null,
		], $existing));
	}

	public function testUnnamedWaypointMatchesNamedStopByDayAndDistance(): void {
		$existing = [
			['day' => '2026-09-01', 'normName' => 'salzburg', 'latitude' => 47.8095, 'longitude' => 13.0550],
		];

		// Unnamed waypoint matches even after Tripbook named the stop.
		$this->assertTrue(StopVisits::isDuplicateWaypoint([
			'name' => null,
			'latitude' => 47.8095,
			'longitude' => 13.0550,
			'date' => '2026-09-01',
			'note' => null,
		], $existing));

		$this->assertTrue(StopVisits::isDuplicateWaypoint([
			'name' => '   ',
			'latitude' => 47.8096,
			'longitude' => 13.0550,
			'date' => '2026-09-01',
			'note' => null,
		], $existing));

		// Different day or >= 25 m away still does not match.
		$this->assertFalse(StopVisits::isDuplicateWaypoint([
			'name' => null,
			'latitude' => 47.8095,
			'longitude' => 13.0550,
			'date' => '2026-09-02',
			'note' => null,
		], $existing));

		$this->assertFalse(StopVisits::isDuplicateWaypoint([
			'name' => null,
			'latitude' => 47.8098,
			'longitude' => 13.0550,
			'date' => '2026-09-01',
			'note' => null,
		], $existing));
	}

	public function testStopSignaturesKeepBothStopAndPhotoDayAndPosition(): void {
		$stopNear = new Stop();
		$stopNear->id = 's1';
		$stopNear->tripId = 't1';
		$stopNear->name = 'Reykjavik';
		$stopNear->date = '2026-08-12';
		$stopNear->latitude = 64.1350;
		$stopNear->longitude = -21.8954;

		$photo55mAway = new TripPhoto();
		$photo55mAway->id = 'p1';
		$photo55mAway->tripId = 't1';
		$photo55mAway->stopId = 's1';
		$photo55mAway->takenAt = '2026-08-12T23:59:00';
		$photo55mAway->latitude = 64.1355;
		$photo55mAway->longitude = -21.8954;
		$photo55mAway->hidden = false;

		$stopOtherDay = new Stop();
		$stopOtherDay->id = 's2';
		$stopOtherDay->tripId = 't1';
		$stopOtherDay->name = 'Vik';
		$stopOtherDay->date = '2026-08-14';
		$stopOtherDay->latitude = 63.5321;
		$stopOtherDay->longitude = -19.5114;

		$photoOtherDay = new TripPhoto();
		$photoOtherDay->id = 'p2';
		$photoOtherDay->tripId = 't1';
		$photoOtherDay->stopId = 's2';
		$photoOtherDay->takenAt = '2026-08-13T00:01:00';
		$photoOtherDay->latitude = 63.5321;
		$photoOtherDay->longitude = -19.5114;
		$photoOtherDay->hidden = false;

		$hiddenStop = new Stop();
		$hiddenStop->id = 's3';
		$hiddenStop->tripId = 't1';
		$hiddenStop->name = 'Hidden';
		$hiddenStop->date = '2026-08-12';
		$hiddenStop->latitude = 64.0000;
		$hiddenStop->longitude = -21.0000;

		$hiddenPhoto = new TripPhoto();
		$hiddenPhoto->id = 'p3';
		$hiddenPhoto->tripId = 't1';
		$hiddenPhoto->stopId = 's3';
		$hiddenPhoto->takenAt = '2026-08-12T10:00:00';
		$hiddenPhoto->latitude = 64.0000;
		$hiddenPhoto->longitude = -21.0000;
		$hiddenPhoto->hidden = true;

		$signatures = StopVisits::stopSignatures(
			[$stopNear, $stopOtherDay, $hiddenStop],
			[$photo55mAway, $photoOtherDay, $hiddenPhoto],
		);

		// Matches stop 1 by its own coordinates (despite photo 55 m away) AND by its photo's coordinates.
		$this->assertTrue(StopVisits::isDuplicateWaypoint([
			'name' => 'Reykjavik',
			'latitude' => 64.1350,
			'longitude' => -21.8954,
			'date' => '2026-08-12',
			'note' => null,
		], $signatures));
		$this->assertTrue(StopVisits::isDuplicateWaypoint([
			'name' => 'Reykjavik',
			'latitude' => 64.1355,
			'longitude' => -21.8954,
			'date' => '2026-08-12',
			'note' => null,
		], $signatures));

		// Matches stop 2 by its own day (2026-08-14) AND by its photo's day (2026-08-13), not an unrelated day.
		$this->assertTrue(StopVisits::isDuplicateWaypoint([
			'name' => 'Vik',
			'latitude' => 63.5321,
			'longitude' => -19.5114,
			'date' => '2026-08-14',
			'note' => null,
		], $signatures));
		$this->assertTrue(StopVisits::isDuplicateWaypoint([
			'name' => 'Vik',
			'latitude' => 63.5321,
			'longitude' => -19.5114,
			'date' => '2026-08-13',
			'note' => null,
		], $signatures));
		$this->assertFalse(StopVisits::isDuplicateWaypoint([
			'name' => 'Vik',
			'latitude' => 63.5321,
			'longitude' => -19.5114,
			'date' => '2026-08-15',
			'note' => null,
		], $signatures));

		// Stop whose only photos are hidden is excluded.
		$this->assertFalse(StopVisits::isDuplicateWaypoint([
			'name' => 'Hidden',
			'latitude' => 64.0000,
			'longitude' => -21.0000,
			'date' => '2026-08-12',
			'note' => null,
		], $signatures));
	}
}
