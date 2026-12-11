<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

use OCA\Tripbook\Db\Place;
use OCA\Tripbook\Db\Stop;
use OCA\Tripbook\Db\Trip;
use OCA\Tripbook\Db\TripPhoto;
use OCA\Tripbook\Db\TripShare;
use OCA\Tripbook\ResponseDefinitions;

/**
 * Pure projection of a trip for a public share: enforces visibility toggles, excludes hidden
 * photos, omits internal identifiers, and excludes stops and photos within 1 km of the owner's home.
 *
 * @psalm-import-type TripbookTripRoute from ResponseDefinitions
 *
 * @psalm-type TripbookPublicStop = array{
 *     id: string,
 *     name: ?string,
 *     placeName: ?string,
 *     note: ?string,
 *     date: ?string,
 *     latitude: ?float,
 *     longitude: ?float,
 *     position: ?int,
 * }
 * @psalm-type TripbookPublicPhoto = array{
 *     id: string,
 *     takenAt: ?string,
 *     latitude: ?float,
 *     longitude: ?float,
 *     stopId: ?string,
 * }
 * @psalm-type TripbookPublicFigures = array{
 *     days: int,
 *     stops: int,
 *     photos: int,
 *     distanceM: ?int,
 * }
 * @psalm-type TripbookPublicTrip = array{
 *     token: string,
 *     name: string,
 *     startDate: ?string,
 *     endDate: ?string,
 *     notes: ?string,
 *     dayNotes: ?array<string, string>,
 *     coverPhotoId: ?string,
 *     showMap: bool,
 *     showFigures: bool,
 *     showDays: bool,
 *     showNotes: bool,
 *     showPhotos: bool,
 *     figures: ?TripbookPublicFigures,
 *     stops: list<TripbookPublicStop>,
 *     photos: list<TripbookPublicPhoto>,
 *     route: ?TripbookTripRoute,
 * }
 */
final class PublicTripProjector {
	/** Coordinates within this radius of the owner's home are never published. */
	public const float HOME_PRIVACY_RADIUS_M = 1000.0;
	private const int MAX_PLANNED_DAYS = 366;

	/**
	 * Excludes hidden photos as well as stops and photos located within 1 km of the owner's home,
	 * and strips coordinates from places near home, so that neither the public payload, its route,
	 * nor its photo previews reveal where the owner lives.
	 *
	 * @param list<TripPhoto> $rawPhotos
	 * @param list<Stop> $rawStops
	 * @param list<Place> $rawPlaces
	 * @param array{float, float}|null $home
	 * @return array{photos: list<TripPhoto>, stops: list<Stop>, places: list<Place>}
	 */
	public static function sanitize(array $rawPhotos, array $rawStops, array $rawPlaces, ?array $home): array {
		$placesById = [];
		foreach ($rawPlaces as $place) {
			$placesById[$place->id] = $place;
		}

		// Track per-stop located photo counts so a photo-backed stop whose located photos all lie
		// within 1 km of home is excluded completely (no stop name, note, date or home photos).
		/** @var array<string, array{located: int, nearHome: int}> $stopPhotoLocation */
		$stopPhotoLocation = [];
		foreach ($rawPhotos as $photo) {
			if ($photo->hidden || $photo->stopId === null || $photo->latitude === null || $photo->longitude === null) {
				continue;
			}
			$stopPhotoLocation[$photo->stopId] ??= ['located' => 0, 'nearHome' => 0];
			$stopPhotoLocation[$photo->stopId]['located']++;
			if (self::isNearHome($photo->latitude, $photo->longitude, $home)) {
				$stopPhotoLocation[$photo->stopId]['nearHome']++;
			}
		}

		/** @var array<string, true> $homeStopIds */
		$homeStopIds = [];
		$stops = [];
		foreach ($rawStops as $stop) {
			$confirmedPlace = ($stop->match === Stop::MATCH_CONFIRMED && $stop->placeId !== null)
				? ($placesById[$stop->placeId] ?? null)
				: null;
			$photoCounts = $stopPhotoLocation[$stop->id] ?? null;
			$allLocatedPhotosNearHome = $photoCounts !== null
				&& $photoCounts['located'] > 0
				&& $photoCounts['nearHome'] === $photoCounts['located'];
			$stopNearHome = self::isNearHome($stop->latitude, $stop->longitude, $home)
				|| ($confirmedPlace !== null && self::isNearHome($confirmedPlace->latitude, $confirmedPlace->longitude, $home))
				|| $allLocatedPhotosNearHome;
			if ($stopNearHome) {
				$homeStopIds[$stop->id] = true;
				continue;
			}
			$stops[] = clone $stop;
		}

		$photos = [];
		foreach ($rawPhotos as $photo) {
			if ($photo->hidden) {
				continue;
			}
			if (self::isNearHome($photo->latitude, $photo->longitude, $home)) {
				continue;
			}
			if ($photo->stopId !== null && isset($homeStopIds[$photo->stopId])) {
				continue;
			}
			$photos[] = clone $photo;
		}

		$places = [];
		foreach ($rawPlaces as $place) {
			$copy = clone $place;
			if (self::isNearHome($copy->latitude, $copy->longitude, $home)) {
				$copy->latitude = null;
				$copy->longitude = null;
			}
			$places[] = $copy;
		}
		return ['photos' => $photos, 'stops' => $stops, 'places' => $places];
	}

	/**
	 * @param list<TripPhoto> $visiblePhotos already sanitized (visible only, home stripped)
	 * @param list<TripPhoto> $allPhotos all live photos (hidden included) to distinguish manual vs emptied stops
	 * @param list<Stop> $stops already sanitized (home stripped)
	 * @param list<Place> $places already sanitized (home stripped)
	 * @param list<StopPosition> $positions located stop positions of the sanitized trip
	 * @param ?TripbookTripRoute $fullRoute computed over `$positions`, or null when neither map nor figures are shown
	 * @return TripbookPublicTrip
	 */
	public static function project(
		TripShare $share,
		Trip $trip,
		array $visiblePhotos,
		array $allPhotos,
		array $stops,
		array $places,
		array $positions,
		?array $fullRoute,
	): array {
		$figures = $share->showFigures
			? self::figuresOf($trip, $stops, $visiblePhotos, $allPhotos, $positions, $fullRoute)
			: null;

		$coverPhotoId = $share->showPhotos ? self::coverPhotoId($trip, $visiblePhotos) : null;
		$includeContent = $share->showDays || $share->showMap;
		$publicPhotos = ($share->showPhotos && $includeContent)
			? self::serializePhotos($visiblePhotos, $share->showMap)
			: [];
		$publicStops = $includeContent
			? self::serializeStops($stops, $visiblePhotos, $allPhotos, $places, $positions, $share->showMap, $share->showNotes)
			: [];

		return [
			'token' => $share->token,
			'name' => $trip->name,
			'startDate' => $trip->startDate,
			'endDate' => $trip->endDate,
			'notes' => $share->showNotes ? $trip->notes : null,
			'dayNotes' => ($share->showNotes && $share->showDays) ? $trip->dayNotes : null,
			'coverPhotoId' => $coverPhotoId,
			'showMap' => $share->showMap,
			'showFigures' => $share->showFigures,
			'showDays' => $share->showDays,
			'showNotes' => $share->showNotes,
			'showPhotos' => $share->showPhotos,
			'figures' => $figures,
			'stops' => $publicStops,
			'photos' => $publicPhotos,
			'route' => $share->showMap ? $fullRoute : null,
		];
	}

	/** @param array{float, float}|null $home */
	private static function isNearHome(?float $lat, ?float $lon, ?array $home): bool {
		if ($home === null || $lat === null || $lon === null) {
			return false;
		}
		return Distance::metres($lat, $lon, $home[0], $home[1]) <= self::HOME_PRIVACY_RADIUS_M;
	}

	/** @param list<TripPhoto> $visiblePhotos */
	private static function coverPhotoId(Trip $trip, array $visiblePhotos): ?string {
		if ($trip->coverPhotoId !== null) {
			foreach ($visiblePhotos as $photo) {
				if ($photo->id === $trip->coverPhotoId) {
					return $photo->id;
				}
			}
		}
		$ordered = TripPhotos::inTheOrderTaken($visiblePhotos);
		return $ordered[0]->id ?? null;
	}

	/**
	 * @param list<TripPhoto> $photos
	 * @return list<TripbookPublicPhoto>
	 */
	private static function serializePhotos(array $photos, bool $includeCoords): array {
		return array_map(static fn (TripPhoto $photo): array => [
			'id' => $photo->id,
			'takenAt' => $photo->takenAt,
			'latitude' => $includeCoords ? $photo->latitude : null,
			'longitude' => $includeCoords ? $photo->longitude : null,
			'stopId' => $photo->stopId,
		], TripPhotos::inTheOrderTaken($photos));
	}

	/**
	 * @param list<Stop> $stops
	 * @param list<TripPhoto> $visiblePhotos already sanitized (visible only, home stripped)
	 * @param list<TripPhoto> $allPhotos
	 * @param list<Place> $places
	 * @param list<StopPosition> $positions home-sanitized located stop positions in visit order
	 * @return list<TripbookPublicStop>
	 */
	private static function serializeStops(
		array $stops,
		array $visiblePhotos,
		array $allPhotos,
		array $places,
		array $positions,
		bool $includeCoords,
		bool $includeNotes,
	): array {
		$placesById = [];
		foreach ($places as $place) {
			$placesById[$place->id] = $place;
		}
		$positionsByStop = [];
		foreach ($positions as $position) {
			$positionsByStop[$position->stopId] = $position;
		}
		$earliestTakenByStop = [];
		foreach ($visiblePhotos as $photo) {
			if ($photo->stopId !== null && $photo->takenAt !== null) {
				if (!isset($earliestTakenByStop[$photo->stopId]) || $photo->takenAt < $earliestTakenByStop[$photo->stopId]) {
					$earliestTakenByStop[$photo->stopId] = $photo->takenAt;
				}
			}
		}
		[$visibleStopIds, $anyPhotoStopIds] = self::stopPhotoSets($allPhotos, $visiblePhotos);

		/** @var list<array{stop: Stop, place: ?Place, date: ?string, firstTaken: ?string, lat: ?float, lon: ?float}> $shown */
		$shown = [];
		foreach ($stops as $stop) {
			if (!self::isShownStop($stop, $visibleStopIds, $anyPhotoStopIds)) {
				continue;
			}
			$confirmedPlace = ($stop->match === Stop::MATCH_CONFIRMED && $stop->placeId !== null) ? ($placesById[$stop->placeId] ?? null) : null;
			$firstTaken = $earliestTakenByStop[$stop->id] ?? null;
			$date = $firstTaken !== null ? substr($firstTaken, 0, 10) : $stop->date;
			$position = $positionsByStop[$stop->id] ?? null;
			$lat = $position?->latitude ?? $stop->latitude ?? $confirmedPlace?->latitude;
			$lon = $position?->longitude ?? $stop->longitude ?? $confirmedPlace?->longitude;
			$shown[] = [
				'stop' => $stop,
				'place' => $confirmedPlace,
				'date' => $date,
				'firstTaken' => $firstTaken,
				'lat' => $lat,
				'lon' => $lon,
			];
		}

		// Sort in canonical visit order so hidden photos never scramble days or stop numbering.
		usort(
			$shown,
			/**
			 * @param array{stop: Stop, place: ?Place, date: ?string, firstTaken: ?string, lat: ?float, lon: ?float} $a
			 * @param array{stop: Stop, place: ?Place, date: ?string, firstTaken: ?string, lat: ?float, lon: ?float} $b
			 */
			static fn (array $a, array $b): int => [
				$a['date'] === null,
				$a['date'],
				$a['stop']->position === null,
				$a['stop']->position,
				$a['firstTaken'] === null,
				$a['firstTaken'],
				$a['stop']->id,
			] <=> [
				$b['date'] === null,
				$b['date'],
				$b['stop']->position === null,
				$b['stop']->position,
				$b['firstTaken'] === null,
				$b['firstTaken'],
				$b['stop']->id,
			],
		);

		/** @var array<string, int> $dayOrder */
		$dayOrder = [];
		$result = [];
		foreach ($shown as $item) {
			$stop = $item['stop'];
			$dayKey = $item['date'] ?? '';
			$order = $dayOrder[$dayKey] ?? 0;
			$dayOrder[$dayKey] = $order + 1;
			$result[] = [
				'id' => $stop->id,
				'name' => $stop->name,
				'placeName' => $item['place']?->name,
				'note' => $includeNotes ? $stop->note : null,
				'date' => $item['date'],
				'latitude' => $includeCoords ? $item['lat'] : null,
				'longitude' => $includeCoords ? $item['lon'] : null,
				'position' => $stop->position ?? $order,
			];
		}
		return $result;
	}

	/**
	 * @param list<Stop> $stops
	 * @param list<TripPhoto> $visiblePhotos
	 * @param list<TripPhoto> $allPhotos
	 * @param list<StopPosition> $positions
	 * @param ?TripbookTripRoute $route
	 * @return TripbookPublicFigures
	 */
	private static function figuresOf(Trip $trip, array $stops, array $visiblePhotos, array $allPhotos, array $positions, ?array $route): array {
		$dates = self::plannedDates($trip->startDate, $trip->endDate);
		[$visibleStopIds, $anyPhotoStopIds] = self::stopPhotoSets($allPhotos, $visiblePhotos);
		foreach ($visiblePhotos as $photo) {
			if ($photo->takenAt !== null) {
				$dates[substr($photo->takenAt, 0, 10)] = true;
			}
		}
		$shownStops = 0;
		foreach ($stops as $stop) {
			if (self::isShownStop($stop, $visibleStopIds, $anyPhotoStopIds)) {
				$shownStops++;
				if (!isset($visibleStopIds[$stop->id]) && $stop->date !== null) {
					$dates[$stop->date] = true;
				}
			}
		}

		return [
			'days' => count($dates),
			'stops' => $shownStops,
			'photos' => count($visiblePhotos),
			'distanceM' => $route !== null && ($route['distanceM'] > 0 || count($positions) >= 2) ? $route['distanceM'] : null,
		];
	}

	/**
	 * @param list<TripPhoto> $allPhotos
	 * @param list<TripPhoto> $visiblePhotos
	 * @return array{array<string, true>, array<string, true>}
	 */
	private static function stopPhotoSets(array $allPhotos, array $visiblePhotos): array {
		$visibleStopIds = [];
		foreach ($visiblePhotos as $photo) {
			if ($photo->stopId !== null) {
				$visibleStopIds[$photo->stopId] = true;
			}
		}
		$anyPhotoStopIds = [];
		foreach ($allPhotos as $photo) {
			if ($photo->stopId !== null) {
				$anyPhotoStopIds[$photo->stopId] = true;
			}
		}
		return [$visibleStopIds, $anyPhotoStopIds];
	}

	/**
	 * @param array<string, true> $visibleStopIds
	 * @param array<string, true> $anyPhotoStopIds
	 */
	private static function isShownStop(Stop $stop, array $visibleStopIds, array $anyPhotoStopIds): bool {
		if (isset($visibleStopIds[$stop->id])) {
			return true;
		}
		return !isset($anyPhotoStopIds[$stop->id]) && (
			$stop->match === Stop::MATCH_CONFIRMED
			|| $stop->name !== null
			|| $stop->date !== null
			|| $stop->note !== null
			|| $stop->latitude !== null
		);
	}

	/** @return array<string, true> */
	private static function plannedDates(?string $startDate, ?string $endDate): array {
		if ($startDate === null && $endDate === null) {
			return [];
		}
		if ($startDate === null) {
			return [$endDate => true];
		}
		if ($endDate === null || $endDate < $startDate) {
			return [$startDate => true];
		}
		$dates = [];
		$cursor = new \DateTimeImmutable($startDate . 'T00:00:00Z');
		$end = new \DateTimeImmutable($endDate . 'T00:00:00Z');
		for ($i = 0; $i < self::MAX_PLANNED_DAYS && $cursor <= $end; $i++) {
			$dates[$cursor->format('Y-m-d')] = true;
			$cursor = $cursor->modify('+1 day');
		}
		return $dates;
	}
}
