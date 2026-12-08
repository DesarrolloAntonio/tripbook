<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

use OCA\Tripbook\Db\Stop;
use OCA\Tripbook\Db\Trip;
use OCA\Tripbook\Db\TripPhoto;
use OCP\IL10N;

/**
 * The cover, localized date range and one-line description of a trip that Nextcloud shows outside
 * the app (dashboard widget, unified search, link previews, public Open Graph metadata).
 */
final class TripSummary {
	private const string SEPARATOR = ' · ';
	private const string RANGE_SEPARATOR = ' – ';

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly IL10N $l10n,
	) {
	}

	/**
	 * The chosen cover while it is visible, else the earliest visible photo.
	 *
	 * @param list<TripPhoto> $visiblePhotos
	 */
	public static function coverPhotoId(Trip $trip, array $visiblePhotos): ?string {
		if ($trip->coverPhotoId !== null) {
			foreach ($visiblePhotos as $photo) {
				if ($photo->id === $trip->coverPhotoId) {
					return $trip->coverPhotoId;
				}
			}
		}
		$first = null;
		foreach ($visiblePhotos as $photo) {
			if ($first === null || self::isEarlier($photo, $first)) {
				$first = $photo;
			}
		}
		return $first?->id;
	}

	/**
	 * Start and end dates (Y-m-d): the trip's own dates, each side falling back to visible photos or stops.
	 *
	 * @param list<TripPhoto> $visiblePhotos
	 * @param list<Stop> $stops
	 * @return array{0: ?string, 1: ?string}
	 */
	public static function dateBounds(Trip $trip, array $visiblePhotos, array $stops = []): array {
		$dates = [];
		foreach ($visiblePhotos as $photo) {
			if ($photo->takenAt !== null) {
				$dates[] = substr($photo->takenAt, 0, 10);
			}
		}
		foreach ($stops as $stop) {
			if ($stop->date !== null) {
				$dates[] = $stop->date;
			}
		}
		sort($dates);
		$start = $trip->startDate ?? ($dates[0] ?? null);
		$end = $trip->endDate ?? ($dates === [] ? null : $dates[count($dates) - 1]);
		return [$start, $end];
	}

	/**
	 * Human-readable localized date range of a trip, e.g. "Aug 12 – Aug 19, 2026".
	 *
	 * @param list<TripPhoto> $visiblePhotos
	 * @param list<Stop> $stops
	 */
	public function dateRange(Trip $trip, array $visiblePhotos, array $stops = []): ?string {
		[$start, $end] = self::dateBounds($trip, $visiblePhotos, $stops);
		return $this->formatDateRange($start, $end);
	}

	/** Formats ISO date bounds (YYYY-MM-DD) into a concise localized range. */
	public function formatDateRange(?string $start, ?string $end): ?string {
		if ($start === null && $end === null) {
			return null;
		}
		$locale = $this->locale();
		if ($start === null || $end === null || $start === $end) {
			$single = $start ?? $end;
			return $single === null ? null : self::formatDate($single, $locale, includeYear: true);
		}
		$sameYear = substr($start, 0, 4) === substr($end, 0, 4);
		$startLabel = self::formatDate($start, $locale, includeYear: !$sameYear);
		$endLabel = self::formatDate($end, $locale, includeYear: true);
		return $startLabel . self::RANGE_SEPARATOR . $endLabel;
	}

	/** "Aug 12 – Aug 19, 2026 · 4 stops · 28 photos", or "Planned" when bare. */
	public function line(?string $dateRange, int $stopCount, int $photoCount, bool $planned): string {
		$parts = [];
		if ($dateRange !== null) {
			$parts[] = $dateRange;
		}
		if ($stopCount > 0) {
			$parts[] = $this->l10n->n('%n stop', '%n stops', $stopCount);
		}
		if ($photoCount > 0) {
			$parts[] = $this->l10n->n('%n photo', '%n photos', $photoCount);
		} elseif ($planned && $parts === []) {
			$parts[] = $this->l10n->t('Planned');
		}
		return implode(self::SEPARATOR, $parts);
	}

	private function locale(): string {
		$code = trim($this->l10n->getLanguageCode());
		return $code === '' ? 'en' : $code;
	}

	private static function formatDate(string $isoDate, string $locale, bool $includeYear): string {
		$date = \DateTimeImmutable::createFromFormat('!Y-m-d', $isoDate, new \DateTimeZone('UTC'));
		if ($date === false) {
			return $isoDate;
		}
		if (class_exists(\IntlDateFormatter::class) && class_exists(\IntlDatePatternGenerator::class)) {
			$skeleton = $includeYear ? 'yMMMd' : 'MMMd';
			/** @var string|false $pattern */
			$pattern = (new \IntlDatePatternGenerator($locale))->getBestPattern($skeleton);
			if (is_string($pattern)) {
				$formatter = new \IntlDateFormatter($locale, \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, 'UTC', \IntlDateFormatter::GREGORIAN, $pattern);
				$formatted = $formatter->format($date);
				if ($formatted !== false) {
					return $formatted;
				}
			}
		}
		return $date->format($includeYear ? 'M j, Y' : 'M j');
	}

	private static function isEarlier(TripPhoto $candidate, TripPhoto $current): bool {
		if ($candidate->takenAt === $current->takenAt) {
			return $candidate->id < $current->id;
		}
		if ($candidate->takenAt === null) {
			return false;
		}
		return $current->takenAt === null || $candidate->takenAt < $current->takenAt;
	}
}
