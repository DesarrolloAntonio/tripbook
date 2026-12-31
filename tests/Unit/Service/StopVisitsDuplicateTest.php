<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Unit\Service;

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
}
