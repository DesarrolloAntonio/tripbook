<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Unit\Service;

use OCA\Tripbook\Db\Place;
use OCA\Tripbook\Service\StopPlaceMatcher;
use OCA\Tripbook\Service\StopPosition;
use PHPUnit\Framework\TestCase;

final class StopPlaceMatcherTest extends TestCase {
	private const float LATITUDE = 64.3;
	private const float LONGITUDE = -20.3;
	/** A degree of latitude is about 111 195 m on the sphere the distances are measured on. */
	private const float METRES_PER_DEGREE = 111_194.93;

	private function stop(string $id, float $metresNorth = 0.0): StopPosition {
		return new StopPosition($id, self::LATITUDE + $metresNorth / self::METRES_PER_DEGREE, self::LONGITUDE);
	}

	private function place(string $id, ?float $metresNorth): Place {
		$place = new Place();
		$place->id = $id;
		$place->latitude = $metresNorth === null ? null : self::LATITUDE + $metresNorth / self::METRES_PER_DEGREE;
		$place->longitude = $metresNorth === null ? null : self::LONGITUDE;
		return $place;
	}

	public function testAPlaceWithinTheRadiusOfAStopIsSuggestedForIt(): void {
		$this->assertSame(['stop' => 'near'], StopPlaceMatcher::suggest([$this->stop('stop')], [$this->place('near', 299.0)], 300));
	}

	public function testAPlaceFartherThanTheRadiusIsNot(): void {
		$this->assertSame([], StopPlaceMatcher::suggest([$this->stop('stop')], [$this->place('far', 301.0)], 300));
	}

	public function testTheNearestOfTwoPlacesWins(): void {
		$places = [$this->place('farther', 200.0), $this->place('nearer', -50.0), $this->place('far', 250.0)];

		$this->assertSame(['stop' => 'nearer'], StopPlaceMatcher::suggest([$this->stop('stop')], $places, 300));
	}

	public function testAPlaceWithoutCoordinatesIsNeverSuggested(): void {
		$this->assertSame([], StopPlaceMatcher::suggest([$this->stop('stop')], [$this->place('nowhere', null)], 300));
	}

	public function testTwoStopsMayBeAtTheSamePlaceAndAStopWithNoneNearIsLeftOut(): void {
		$stops = [$this->stop('first night'), $this->stop('second night', 20.0), $this->stop('elsewhere', 5000.0)];

		$this->assertSame(
			['first night' => 'hotel', 'second night' => 'hotel'],
			StopPlaceMatcher::suggest($stops, [$this->place('hotel', 10.0)], 300),
		);
	}
}
