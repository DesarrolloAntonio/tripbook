<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

use OCA\Tripbook\Db\Travel;
use OCP\IL10N;

/**
 * Words for a drive time; the same rounding and wording as the web UI.
 */
final class DriveTime {
	private const int SECONDS_PER_MINUTE = 60;
	private const int MINUTES_PER_HOUR = 60;

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly IL10N $l10n,
	) {
	}

	/** The drive time of a place; null unless its travel was calculated (a failed or pending one has no usable duration). */
	public function ofTravel(?string $travelStatus, ?int $seconds): ?string {
		return $travelStatus === Travel::OK && $seconds !== null ? $this->format($seconds) : null;
	}

	/** "1 h 40 min", "2 h" or "40 min"; rounded to the minute. */
	public function format(int $seconds): string {
		$totalMinutes = (int)round($seconds / self::SECONDS_PER_MINUTE);
		$hours = intdiv($totalMinutes, self::MINUTES_PER_HOUR);
		$minutes = $totalMinutes % self::MINUTES_PER_HOUR;

		$parts = [];
		if ($hours > 0) {
			$parts[] = $this->l10n->n('%n h', '%n h', $hours);
		}
		if ($minutes > 0 || $hours === 0) {
			$parts[] = $this->l10n->n('%n min', '%n min', $minutes);
		}
		return implode(' ', $parts);
	}
}
