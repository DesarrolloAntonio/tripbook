<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

use OCA\Tripbook\Db\TripPhoto;

/**
 * The stop that is going on while the photos of a trip are read in the order they were taken.
 */
final class OpenStop {
	/** @var list<TripPhoto> the photos this grouping added, in the order they were taken */
	public array $added = [];

	private int $firstTakenAt;
	private int $lastTakenAt;
	private ?float $latitude;
	private ?float $longitude;

	/** @param ?string $stopId null for a stop that does not exist yet */
	public function __construct(
		public readonly ?string $stopId,
		TripPhoto $first,
		int $takenAt,
		private readonly string $date,
	) {
		$this->firstTakenAt = $takenAt;
		$this->lastTakenAt = $takenAt;
		$this->latitude = $first->latitude;
		$this->longitude = $first->longitude;
	}

	/** The photo was taken here: the same day, soon after the last photo, and near the first located one. */
	public function takes(TripPhoto $photo, int $takenAt, string $date): bool {
		if ($date !== $this->date || $takenAt - $this->lastTakenAt > StopGrouper::MAX_GAP_SECONDS) {
			return false;
		}
		if ($photo->latitude === null || $photo->longitude === null || $this->latitude === null || $this->longitude === null) {
			return true;
		}
		return Distance::metres($this->latitude, $this->longitude, $photo->latitude, $photo->longitude) <= StopGrouper::JOIN_RADIUS_METRES;
	}

	/** Moves the stop on to a photo of it; the first located photo fixes where the stop is. */
	public function reach(TripPhoto $photo, int $takenAt): void {
		$this->lastTakenAt = max($this->lastTakenAt, $takenAt);
		$this->latitude ??= $photo->latitude;
		$this->longitude ??= $photo->longitude;
	}

	/** Merges a bouncing or GPS-spike stop into this stop. */
	public function absorb(self $other): void {
		$this->added = [...$this->added, ...$other->added];
		$this->lastTakenAt = max($this->lastTakenAt, $other->lastTakenAt);
		$this->latitude ??= $other->latitude;
		$this->longitude ??= $other->longitude;
	}

	public function date(): string {
		return $this->date;
	}

	public function firstTakenAt(): int {
		return $this->firstTakenAt;
	}

	public function lastTakenAt(): int {
		return $this->lastTakenAt;
	}

	public function latitude(): ?float {
		return $this->latitude;
	}

	public function longitude(): ?float {
		return $this->longitude;
	}
}
