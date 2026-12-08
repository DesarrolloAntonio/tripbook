<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Unit\Service;

use OCA\Tripbook\Db\Stop;
use OCA\Tripbook\Db\Trip;
use OCA\Tripbook\Db\TripPhoto;
use OCA\Tripbook\Service\TripSummary;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

final class TripSummaryTest extends TestCase {
	private function summary(string $lang = 'en'): TripSummary {
		$l10n = $this->createStub(IL10N::class);
		$l10n->method('getLanguageCode')->willReturn($lang);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => $text);
		$l10n->method('n')->willReturnCallback(static fn (string $one, string $many, int $count): string => str_replace('%n', (string)$count, $count === 1 ? $one : $many));
		return new TripSummary($l10n);
	}

	private function trip(?string $start = null, ?string $end = null, ?string $coverPhotoId = null): Trip {
		$trip = new Trip();
		$trip->id = '01950000-0000-7000-8000-000000000001';
		$trip->name = 'Trip';
		$trip->startDate = $start;
		$trip->endDate = $end;
		$trip->coverPhotoId = $coverPhotoId;
		return $trip;
	}

	private function photo(string $id, ?string $takenAt = null): TripPhoto {
		$photo = new TripPhoto();
		$photo->id = $id;
		$photo->takenAt = $takenAt;
		return $photo;
	}

	private function stop(?string $date): Stop {
		$stop = new Stop();
		$stop->date = $date;
		return $stop;
	}

	public function testCoverPrefersExplicitVisibleCoverThenEarliestDatedPhoto(): void {
		$late = $this->photo('p2', '2026-08-14T12:00:00');
		$early = $this->photo('p1', '2026-08-12T09:00:00');
		$undated = $this->photo('p0', null);

		$this->assertSame('p2', TripSummary::coverPhotoId($this->trip(coverPhotoId: 'p2'), [$undated, $late, $early]));
		$this->assertSame('p1', TripSummary::coverPhotoId($this->trip(coverPhotoId: 'missing'), [$undated, $late, $early]));
		$this->assertSame('p0', TripSummary::coverPhotoId($this->trip(), [$undated]));
		$this->assertNull(TripSummary::coverPhotoId($this->trip(), []));
	}

	public function testDateRangeCombinesTripDatesPhotoDatesAndStopDates(): void {
		$summary = $this->summary('en');

		$this->assertSame(
			'Aug 12 – Aug 15, 2026',
			$summary->dateRange($this->trip(), [$this->photo('p1', '2026-08-12T09:00:00')], [$this->stop('2026-08-15')]),
		);
		$this->assertSame(
			'Sep 1, 2026',
			$summary->dateRange($this->trip('2026-09-01', '2026-09-01'), []),
		);
		$this->assertSame(
			'Sep 1 – Sep 4, 2026',
			$summary->dateRange($this->trip('2026-09-01', null), [], [$this->stop('2026-09-04')]),
		);
		$this->assertSame(
			'Dec 29, 2026 – Jan 3, 2027',
			$summary->dateRange($this->trip('2026-12-29', '2027-01-03'), []),
		);
		$this->assertNull($summary->dateRange($this->trip(), [], [$this->stop(null)]));
	}

	public function testLineFormatsCountsAndPlannedFallback(): void {
		$summary = $this->summary();

		$this->assertSame('2026-08-12 – 2026-08-15 · 2 stops · 1 photo', $summary->line('2026-08-12 – 2026-08-15', 2, 1, false));
		$this->assertSame('2026-09-01 · 1 stop', $summary->line('2026-09-01', 1, 0, true));
		$this->assertSame('Planned', $summary->line(null, 0, 0, true));
		$this->assertSame('', $summary->line(null, 0, 0, false));
	}
}
