<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Unit\Service;

use OCA\Tripbook\Db\TripPhoto;
use OCA\Tripbook\Service\StopGrouper;
use PHPUnit\Framework\TestCase;

final class StopGrouperTest extends TestCase {
	private const float LATITUDE = 64.0;
	private const float LONGITUDE = -21.0;
	/** A degree of latitude is about 111.2 km: 333 m and 445 m north. */
	private const float NEAR = 0.003;
	private const float FAR = 0.004;

	private int $nextId = 1;

	private function photo(?string $takenAt, ?float $latitudeOffset = 0.0, ?string $stopId = null, bool $hidden = false): TripPhoto {
		$photo = new TripPhoto();
		$photo->id = sprintf('photo-%02d', $this->nextId++);
		$photo->takenAt = $takenAt;
		$photo->latitude = $latitudeOffset === null ? null : self::LATITUDE + $latitudeOffset;
		$photo->longitude = $latitudeOffset === null ? null : self::LONGITUDE;
		$photo->stopId = $stopId;
		$photo->hidden = $hidden;
		return $photo;
	}

	/**
	 * @param list<TripPhoto> $photos
	 * @return list<list<string>> photo ids of each new stop
	 */
	private function newStops(array $photos): array {
		return array_map(
			static fn (array $stop): array => array_map(static fn (TripPhoto $photo): string => $photo->id, $stop),
			(new StopGrouper())->plan($photos)->newStops,
		);
	}

	public function testPhotosTakenAroundOneSpotAreOneStopInTheOrderTheyWereTaken(): void {
		$later = $this->photo('2026-08-12T10:30:00', self::NEAR);
		$first = $this->photo('2026-08-12T10:00:00');

		$this->assertSame([[$first->id, $later->id]], $this->newStops([$later, $first]));
	}

	public function testAPhotoFartherThanTheRadiusFromTheFirstOneStartsAnotherStop(): void {
		$first = $this->photo('2026-08-12T10:00:00');
		$far = $this->photo('2026-08-12T10:10:00', self::FAR);

		$this->assertSame([[$first->id], [$far->id]], $this->newStops([$first, $far]));
	}

	public function testTheRadiusIsMeasuredFromTheFirstPhotoSoAStopDoesNotDrift(): void {
		$first = $this->photo('2026-08-12T10:00:00');
		$near = $this->photo('2026-08-12T10:10:00', self::NEAR);
		$nearTheSecondOnly = $this->photo('2026-08-12T10:20:00', self::NEAR + self::NEAR);

		$this->assertSame([[$first->id, $near->id], [$nearTheSecondOnly->id]], $this->newStops([$first, $near, $nearTheSecondOnly]));
	}

	public function testALongPauseOnTheSameSpotStartsAnotherStop(): void {
		$first = $this->photo('2026-08-12T10:00:00');
		$sixHoursLater = $this->photo('2026-08-12T16:00:00');
		$afterThePause = $this->photo('2026-08-12T22:00:01');

		$this->assertSame([[$first->id, $sixHoursLater->id], [$afterThePause->id]], $this->newStops([$first, $sixHoursLater, $afterThePause]));
	}

	public function testAStopNeverCrossesMidnight(): void {
		$evening = $this->photo('2026-08-12T23:59:00');
		$nextDay = $this->photo('2026-08-13T00:01:00');

		$this->assertSame([[$evening->id], [$nextDay->id]], $this->newStops([$evening, $nextDay]));
	}

	public function testAPhotoWithoutPositionJoinsTheStopGoingOnAndNeverStartsOne(): void {
		$alone = $this->photo('2026-08-12T09:00:00', null);
		$first = $this->photo('2026-08-12T10:00:00');
		$between = $this->photo('2026-08-12T10:05:00', null);
		$last = $this->photo('2026-08-12T10:10:00', self::NEAR);

		$this->assertSame([[$first->id, $between->id, $last->id]], $this->newStops([$alone, $first, $between, $last]));
	}

	public function testHiddenAndUndatedPhotosAreLeftAlone(): void {
		$hidden = $this->photo('2026-08-12T10:00:00', hidden: true);
		$undated = $this->photo(null);

		$this->assertSame([], $this->newStops([$hidden, $undated]));
	}

	public function testAPhotoThatHasAStopKeepsItAndTheNextNearOneJoinsIt(): void {
		$placed = $this->photo('2026-08-12T10:00:00', stopId: 'stop-1');
		$near = $this->photo('2026-08-12T10:10:00', self::NEAR);
		$far = $this->photo('2026-08-12T10:20:00', self::FAR);

		$plan = (new StopGrouper())->plan([$placed, $near, $far]);

		$this->assertSame(['stop-1' => [$near]], $plan->joins);
		$this->assertSame([[$far]], $plan->newStops);
	}

	public function testNothingToDoIsAnEmptyPlan(): void {
		$placed = $this->photo('2026-08-12T10:00:00', stopId: 'stop-1');

		$this->assertTrue((new StopGrouper())->plan([$placed])->isEmpty());
		$this->assertFalse((new StopGrouper())->plan([$this->photo('2026-08-12T10:00:00')])->isEmpty());
	}

	public function testShortPingPongBetweenNearbyPointsCollapsesIntoOneStop(): void {
		// 445 m apart (just over JOIN_RADIUS_METRES = 400 m) alternating within a few minutes.
		$a1 = $this->photo('2026-08-12T18:10:00', 0.0);
		$b1 = $this->photo('2026-08-12T18:12:00', self::FAR);
		$a2 = $this->photo('2026-08-12T18:14:00', 0.0);
		$b2 = $this->photo('2026-08-12T18:15:00', self::FAR);
		$a3 = $this->photo('2026-08-12T18:16:00', 0.0);

		$this->assertSame(
			[[$a1->id, $b1->id, $a2->id, $b2->id, $a3->id]],
			$this->newStops([$a1, $b1, $a2, $b2, $a3]),
		);
	}

	public function testImpossibleSpeedGpsSpikeCollapsesIntoSurroundingStop(): void {
		// ~4.45 km jump in 30 seconds (> 500 km/h) and immediate return.
		$a1 = $this->photo('2026-08-12T10:00:00', 0.0);
		$spike = $this->photo('2026-08-12T10:00:30', 0.04);
		$a2 = $this->photo('2026-08-12T10:01:00', 0.0);

		$this->assertSame(
			[[$a1->id, $spike->id, $a2->id]],
			$this->newStops([$a1, $spike, $a2]),
		);
	}
}
