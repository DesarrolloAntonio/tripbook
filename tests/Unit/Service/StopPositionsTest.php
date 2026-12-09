<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Unit\Service;

use OCA\Tripbook\Db\Place;
use OCA\Tripbook\Db\Stop;
use OCA\Tripbook\Db\TripPhoto;
use OCA\Tripbook\Service\StopPosition;
use OCA\Tripbook\Service\StopPositions;
use PHPUnit\Framework\TestCase;

final class StopPositionsTest extends TestCase {
	private int $nextPhoto = 0;

	private function photo(?string $stopId, ?string $takenAt, ?float $latitude = null, ?float $longitude = null, bool $hidden = false): TripPhoto {
		$photo = new TripPhoto();
		$photo->id = sprintf('photo-%04d', ++$this->nextPhoto);
		$photo->stopId = $stopId;
		$photo->takenAt = $takenAt;
		$photo->latitude = $latitude;
		$photo->longitude = $longitude;
		$photo->hidden = $hidden;
		return $photo;
	}

	public function testAStopUsesItsFirstVisibleLocatedPhotoAndCollectsChronologicalWaypoints(): void {
		$positions = StopPositions::of([
			$this->photo('geysir', '2026-08-12T10:10:00', 64.2, -20.4),
			$this->photo('geysir', '2026-08-12T10:00:00', 64.0, -20.0),
			$this->photo('geysir', '2026-08-12T10:20:00'),
			$this->photo('geysir', '2026-08-12T09:50:00', 10.0, 10.0, hidden: true),
		]);

		$this->assertEquals([
			new StopPosition('geysir', 64.0, -20.0, [[64.0, -20.0], [64.2, -20.4]]),
		], $positions);
	}

	public function testStopsComeInTheOrderTheyWereFirstPhotographedUndatedOnesLast(): void {
		$positions = StopPositions::of([
			$this->photo('undated', null, 1.0, 1.0),
			$this->photo('second', '2026-08-12T12:00:00', 2.0, 2.0),
			$this->photo('first', '2026-08-12T11:00:00', 3.0, 3.0),
			$this->photo('second', '2026-08-12T09:00:00'),
		]);

		$this->assertSame(['second', 'first', 'undated'], array_map(static fn (StopPosition $position): string => $position->stopId, $positions));
	}

	public function testPhotosWithoutAStopAndStopsWithoutAPositionAreLeftOut(): void {
		$this->assertSame([], StopPositions::of([
			$this->photo(null, '2026-08-12T10:00:00', 64.0, -20.0),
			$this->photo('nowhere', '2026-08-12T10:00:00'),
			$this->photo('hidden', '2026-08-12T10:00:00', 64.0, -20.0, hidden: true),
		]));
	}

	public function testCanBeFilteredToOneDayOrUndatedStops(): void {
		$photos = [
			$this->photo('day1', '2026-08-12T23:50:00', 64.0, -20.0),
			$this->photo('day1', '2026-08-13T00:10:00', 64.0, -20.0),
			$this->photo('day2', '2026-08-13T10:00:00', 64.5, -20.5),
			$this->photo('undated', null, 65.0, -21.0),
		];

		$ids = static fn (array $positions): array => array_map(static fn (StopPosition $position): string => $position->stopId, $positions);
		$this->assertSame(['day1'], $ids(StopPositions::of($photos, '2026-08-12')));
		$this->assertSame(['day2'], $ids(StopPositions::of($photos, '2026-08-13')));
		$this->assertSame(['undated'], $ids(StopPositions::of($photos, StopPositions::UNDATED)));
	}

	public function testPhotoLessConfirmedStopsTakeTheirPlacesCoordinatesAndDate(): void {
		$stop = new Stop();
		$stop->id = 'manual';
		$stop->placeId = 'p1';
		$stop->match = Stop::MATCH_CONFIRMED;
		$stop->date = '2026-08-13';
		$place = new Place();
		$place->id = 'p1';
		$place->latitude = 47.5622;
		$place->longitude = 13.6493;

		$positions = StopPositions::of(
			[$this->photo('photo-stop', '2026-08-12T10:00:00', 64.0, -20.0)],
			null,
			[$stop],
			[$place],
		);

		$this->assertEquals([
			new StopPosition('photo-stop', 64.0, -20.0),
			new StopPosition('manual', 47.5622, 13.6493),
		], $positions);
		$this->assertEquals([new StopPosition('manual', 47.5622, 13.6493)], StopPositions::of([], '2026-08-13', [$stop], [$place]));
	}

	public function testPlannedStopsUseOwnCoordinatesAndManualOrderWithinADay(): void {
		$second = new Stop();
		$second->id = '01a0-second';
		$second->date = '2026-08-13';
		$second->latitude = 47.2692;
		$second->longitude = 11.4041;
		$second->position = 1;

		$first = new Stop();
		$first->id = '01z0-first';
		$first->date = '2026-08-13';
		$first->latitude = 47.8095;
		$first->longitude = 13.0550;
		$first->position = 0;

		$positions = StopPositions::of([], '2026-08-13', [$second, $first]);

		$this->assertEquals([
			new StopPosition('01z0-first', 47.8095, 13.0550),
			new StopPosition('01a0-second', 47.2692, 11.4041),
		], $positions);
	}
}
