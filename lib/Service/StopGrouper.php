<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

use OCA\Tripbook\Db\TripPhoto;

/**
 * Groups the photos of a trip into stops, reading them in the order they were taken.
 *
 * A photo that has a stop keeps it. A photo without one joins the stop going on when it was
 * taken the same day, at most MAX_GAP_SECONDS after the stop's last photo and, when it has a
 * position, within JOIN_RADIUS_METRES of the stop's first located photo. Otherwise it starts
 * a stop of its own if it has a position, and is left without a stop if it has none. Hidden
 * and undated photos are left alone.
 */
final class StopGrouper {
	public const int JOIN_RADIUS_METRES = 400;
	public const int MAX_GAP_SECONDS = 6 * 3600;

	/** @param list<TripPhoto> $photos the live photos of one trip */
	public function plan(array $photos): StopPlan {
		/** @var list<OpenStop> $stops every stop met, in order; one that is left and met again comes twice */
		$stops = [];
		$open = null;
		foreach (self::inTheOrderTaken($photos) as [$photo, $takenAt, $date]) {
			$stop = self::stopOf($photo, $takenAt, $date, $open);
			if ($stop === null) {
				continue;
			}
			if ($stop !== $open) {
				$stops[] = $open = $stop;
			}
			if ($photo->stopId === null) {
				$stop->added[] = $photo;
			}
			$stop->reach($photo, $takenAt);
		}
		return self::planOf($stops);
	}

	/** The stop the photo belongs to: the one going on, another one, or none. */
	private static function stopOf(TripPhoto $photo, int $takenAt, string $date, ?OpenStop $open): ?OpenStop {
		if ($photo->stopId !== null) {
			return $open?->stopId === $photo->stopId ? $open : new OpenStop($photo->stopId, $photo, $takenAt, $date);
		}
		if ($open !== null && $open->takes($photo, $takenAt, $date)) {
			return $open;
		}
		return $photo->latitude !== null && $photo->longitude !== null ? new OpenStop(null, $photo, $takenAt, $date) : null;
	}

	/** @param list<OpenStop> $stops */
	private static function planOf(array $stops): StopPlan {
		$joins = [];
		$newStops = [];
		foreach ($stops as $stop) {
			if ($stop->added === []) {
				continue;
			}
			if ($stop->stopId === null) {
				$newStops[] = $stop->added;
			} else {
				$joins[$stop->stopId] = [...($joins[$stop->stopId] ?? []), ...$stop->added];
			}
		}
		return new StopPlan($joins, $newStops);
	}

	/**
	 * @param list<TripPhoto> $photos
	 * @return list<array{TripPhoto, int, string}> each visible dated photo with its time in seconds and its date
	 */
	private static function inTheOrderTaken(array $photos): array {
		/** @var list<array{TripPhoto, int, string}> $dated */
		$dated = [];
		foreach ($photos as $photo) {
			$time = $photo->hidden || $photo->takenAt === null ? false : \DateTimeImmutable::createFromFormat('!' . PhotoFacts::TIME_FORMAT, $photo->takenAt, new \DateTimeZone('UTC'));
			if ($time !== false) {
				$dated[] = [$photo, $time->getTimestamp(), $time->format('Y-m-d')];
			}
		}
		usort(
			$dated,
			/**
			 * @param array{TripPhoto, int, string} $a
			 * @param array{TripPhoto, int, string} $b
			 */
			static fn (array $a, array $b): int => [$a[1], $a[0]->id] <=> [$b[1], $b[0]->id],
		);
		return $dated;
	}
}
