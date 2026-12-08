<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Dashboard;

use OCA\Tripbook\Db\Stop;
use OCA\Tripbook\Db\StopRepository;
use OCA\Tripbook\Db\Trip;
use OCA\Tripbook\Db\TripPhoto;
use OCA\Tripbook\Db\TripPhotoRepository;
use OCA\Tripbook\Db\TripRepository;
use OCA\Tripbook\Service\PlaceLinks;
use OCA\Tripbook\Service\TripSummary;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Dashboard\Model\WidgetItem;
use OCP\Dashboard\Model\WidgetItems;
use OCP\IL10N;

/**
 * What the Trips dashboard widget lists: upcoming/ongoing trips soonest first, followed by
 * recent past trips and undated trips.
 */
final class TripItems {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly IL10N $l10n,
		private readonly TripRepository $trips,
		private readonly StopRepository $stops,
		private readonly TripPhotoRepository $photos,
		private readonly PlaceLinks $links,
		private readonly TripSummary $summary,
		private readonly ITimeFactory $time,
	) {
	}

	public function build(string $userId, int $limit): WidgetItems {
		$empty = $this->l10n->t('No trips yet');
		if ($limit <= 0) {
			return new WidgetItems([], $empty);
		}

		$liveTrips = $this->trips->findAllLive($userId);
		if ($liveTrips === []) {
			return new WidgetItems([], $empty);
		}

		$stopsByTrip = $this->groupStops($userId);
		$photosByTrip = $this->groupVisiblePhotos($userId);
		$today = gmdate('Y-m-d', $this->time->getTime());

		/** @var list<array{trip: Trip, stops: list<Stop>, photos: list<TripPhoto>, start: ?string, end: ?string}> $entries */
		$entries = [];
		foreach ($liveTrips as $trip) {
			$stops = $stopsByTrip[$trip->id] ?? [];
			$visiblePhotos = $photosByTrip[$trip->id] ?? [];
			[$start, $end] = TripSummary::dateBounds($trip, $visiblePhotos, $stops);
			$entries[] = [
				'trip' => $trip,
				'stops' => $stops,
				'photos' => $visiblePhotos,
				'start' => $start,
				'end' => $end,
			];
		}

		usort(
			$entries,
			/**
			 * @param array{trip: Trip, stops: list<Stop>, photos: list<TripPhoto>, start: ?string, end: ?string} $a
			 * @param array{trip: Trip, stops: list<Stop>, photos: list<TripPhoto>, start: ?string, end: ?string} $b
			 */
			static fn (array $a, array $b): int => self::compare($a, $b, $today),
		);
		$icon = $this->links->appIcon();

		$items = [];
		foreach (array_slice($entries, 0, $limit) as $entry) {
			$trip = $entry['trip'];
			$visiblePhotos = $entry['photos'];
			$stopCount = count($entry['stops']);
			$photoCount = count($visiblePhotos);
			$coverId = TripSummary::coverPhotoId($trip, $visiblePhotos);
			$dateRange = $this->summary->dateRange($trip, $visiblePhotos, $entry['stops']);

			$items[] = new WidgetItem(
				$trip->name,
				$this->summary->line($dateRange, $stopCount, $photoCount, $photoCount === 0),
				$this->links->trip($trip->id),
				$coverId !== null ? $this->links->tripPhotoPreview($coverId, crop: true) : $icon,
				$trip->id,
			);
		}

		return new WidgetItems($items, $empty);
	}

	/** @return array<string, list<Stop>> */
	private function groupStops(string $userId): array {
		$byTrip = [];
		foreach ($this->stops->findAllLive($userId) as $stop) {
			$byTrip[$stop->tripId][] = $stop;
		}
		return $byTrip;
	}

	/** @return array<string, list<TripPhoto>> */
	private function groupVisiblePhotos(string $userId): array {
		$byTrip = [];
		foreach ($this->photos->findAllLive($userId) as $photo) {
			if (!$photo->hidden) {
				$byTrip[$photo->tripId][] = $photo;
			}
		}
		return $byTrip;
	}

	/**
	 * Bucket 0: upcoming or ongoing (end or start >= today) — soonest start first.
	 * Bucket 1: past dated trips — most recent end/start first.
	 * Bucket 2: undated trips — most recently updated first.
	 *
	 * @param array{trip: Trip, stops: list<Stop>, photos: list<TripPhoto>, start: ?string, end: ?string} $a
	 * @param array{trip: Trip, stops: list<Stop>, photos: list<TripPhoto>, start: ?string, end: ?string} $b
	 */
	private static function compare(array $a, array $b, string $today): int {
		$bucketA = self::bucket($a['start'], $a['end'], $today);
		$bucketB = self::bucket($b['start'], $b['end'], $today);
		if ($bucketA !== $bucketB) {
			return $bucketA <=> $bucketB;
		}
		if ($bucketA === 0) {
			$dateCmp = ($a['start'] ?? $a['end'] ?? '') <=> ($b['start'] ?? $b['end'] ?? '');
			if ($dateCmp !== 0) {
				return $dateCmp;
			}
		} elseif ($bucketA === 1) {
			$dateCmp = ($b['end'] ?? $b['start'] ?? '') <=> ($a['end'] ?? $a['start'] ?? '');
			if ($dateCmp !== 0) {
				return $dateCmp;
			}
		}
		$updatedCmp = $b['trip']->updatedAt <=> $a['trip']->updatedAt;
		return $updatedCmp !== 0 ? $updatedCmp : ($b['trip']->id <=> $a['trip']->id);
	}

	private static function bucket(?string $start, ?string $end, string $today): int {
		$anchorEnd = $end ?? $start;
		if ($anchorEnd === null) {
			return 2;
		}
		return $anchorEnd >= $today ? 0 : 1;
	}
}
