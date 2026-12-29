<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

use OCA\Tripbook\Db\Place;
use OCA\Tripbook\Db\PlaceRepository;
use OCA\Tripbook\Db\Stop;
use OCA\Tripbook\Db\StopRepository;
use OCA\Tripbook\Db\Trip;
use OCA\Tripbook\Db\TripPhotoRepository;
use OCA\Tripbook\Db\TripRepository;
use OCA\Tripbook\Db\TripShare;
use OCA\Tripbook\Db\TripShareRepository;
use OCA\Tripbook\Db\UserStateRepository;
use OCA\Tripbook\Exception\NotFound;
use OCA\Tripbook\ResponseDefinitions;
use OCP\Files\SimpleFS\ISimpleFile;

/**
 * Loads a shared trip by public token, delegating privacy sanitization and toggle filtering
 * to PublicTripProjector.
 *
 * @psalm-import-type TripbookPublicTrip from PublicTripProjector
 * @psalm-import-type TripbookTripRoute from ResponseDefinitions
 */
final class PublicTripReader {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly TripShareRepository $shares,
		private readonly TripRepository $trips,
		private readonly StopRepository $stops,
		private readonly TripPhotoRepository $photos,
		private readonly PlaceRepository $places,
		private readonly UserStateRepository $userStates,
		private readonly TripRoute $tripRoute,
		private readonly TripPhotos $tripPhotos,
	) {
	}

	/**
	 * @return ?TripbookPublicTrip null when the token is unknown or the trip was deleted
	 */
	public function read(string $token): ?array {
		$resolved = $this->resolve($token);
		if ($resolved === null) {
			return null;
		}
		[$share, $trip] = $resolved;
		$home = $this->ownerHome($share->userId);
		$rawPhotos = $this->photos->findLiveByTrip($share->userId, $trip->id);
		$rawStops = $this->stops->findLiveByTrip($share->userId, $trip->id);
		$rawPlaces = $this->placesOfStops($share->userId, $rawStops);

		$clean = PublicTripProjector::sanitize($rawPhotos, $rawStops, $rawPlaces, $home);
		$positions = StopPositions::of($clean['photos'], null, $clean['stops'], $clean['places']);
		// Never block the public page on OSRM: serve only an already-cached route here and let
		// PublicTripView fetch /s/{token}/route asynchronously when null.
		$fullRoute = ($share->showMap || $share->showFigures) ? $this->tripRoute->cachedBetween($share->userId, $trip->id, $positions, null, true) : null;

		return PublicTripProjector::project(
			$share,
			$trip,
			$clean['photos'],
			$rawPhotos,
			$clean['stops'],
			$clean['places'],
			$positions,
			$fullRoute,
		);
	}

	/**
	 * @return ?TripbookTripRoute null when token is invalid, trip deleted, or map is disabled
	 */
	public function route(string $token, ?string $day = null): ?array {
		$resolved = $this->resolve($token);
		if ($resolved === null || !$resolved[0]->showMap) {
			return null;
		}
		[$share, $trip] = $resolved;
		$home = $this->ownerHome($share->userId);
		$rawPhotos = $this->photos->findLiveByTrip($share->userId, $trip->id);
		$rawStops = $this->stops->findLiveByTrip($share->userId, $trip->id);
		$rawPlaces = $this->placesOfStops($share->userId, $rawStops);
		$clean = PublicTripProjector::sanitize($rawPhotos, $rawStops, $rawPlaces, $home);
		return $this->tripRoute->between($share->userId, $trip->id, StopPositions::of($clean['photos'], $day, $clean['stops'], $clean['places']), $day, true);
	}

	/**
	 * GPX 1.1 export of a shared trip, enforcing home privacy, showMap and showNotes.
	 *
	 * @return array{filename: string, xml: string}|null null when token is invalid, trip deleted, or map is disabled
	 */
	public function gpx(string $token): ?array {
		$resolved = $this->resolve($token);
		if ($resolved === null || !$resolved[0]->showMap) {
			return null;
		}
		[$share, $trip] = $resolved;
		$home = $this->ownerHome($share->userId);
		$rawPhotos = $this->photos->findLiveByTrip($share->userId, $trip->id);
		$rawStops = $this->stops->findLiveByTrip($share->userId, $trip->id);
		$rawPlaces = $this->placesOfStops($share->userId, $rawStops);
		$clean = PublicTripProjector::sanitize($rawPhotos, $rawStops, $rawPlaces, $home);
		$positions = StopPositions::of($clean['photos'], null, $clean['stops'], $clean['places']);
		$route = $this->tripRoute->between($share->userId, $trip->id, $positions, null, true);
		$waypoints = GpxExporter::waypoints($positions, $clean['stops'], $clean['places'], $share->showNotes);
		return [
			'filename' => GpxExporter::filename($trip->name),
			'xml' => GpxExporter::build($trip->name, $share->showNotes ? $trip->notes : null, $waypoints, $route),
		];
	}

	/**
	 * Preview of a visible, home-sanitized photo belonging to the shared trip.
	 *
	 * @throws NotFound unknown/revoked token, photos disabled, hidden/home-near/unknown photo, or no preview
	 */
	public function preview(string $token, string $photoId, int $width, int $height): ISimpleFile {
		$resolved = $this->resolve($token);
		if ($resolved === null || !$resolved[0]->showPhotos) {
			throw new NotFound('Shared photo not available');
		}
		[$share, $trip] = $resolved;
		$photo = $this->photos->findOwned($share->userId, $photoId);
		if ($photo === null || $photo->deleted || $photo->hidden || $photo->tripId !== $trip->id) {
			throw new NotFound('Shared photo not found');
		}
		$home = $this->ownerHome($share->userId);
		if ($home !== null) {
			$rawPhotos = $this->photos->findLiveByTrip($share->userId, $trip->id);
			$rawStops = $this->stops->findLiveByTrip($share->userId, $trip->id);
			$rawPlaces = $this->placesOfStops($share->userId, $rawStops);
			$clean = PublicTripProjector::sanitize($rawPhotos, $rawStops, $rawPlaces, $home);
			$allowed = false;
			foreach ($clean['photos'] as $candidate) {
				if ($candidate->id === $photoId) {
					$allowed = true;
					break;
				}
			}
			if (!$allowed) {
				throw new NotFound('Shared photo not found');
			}
		}
		return $this->tripPhotos->preview($share->userId, $photoId, $width, $height);
	}

	/**
	 * Loads only the live places referenced by `$stops`, avoiding scanning every place of the owner.
	 *
	 * @param list<Stop> $stops
	 * @return list<Place>
	 */
	private function placesOfStops(string $userId, array $stops): array {
		/** @var array<string, true> $placeIds */
		$placeIds = [];
		foreach ($stops as $stop) {
			if ($stop->placeId !== null) {
				$placeIds[$stop->placeId] = true;
			}
		}
		if ($placeIds === []) {
			return [];
		}
		return array_values(array_filter(
			$this->places->findOwnedByIds($userId, array_keys($placeIds)),
			static fn (Place $place): bool => !$place->deleted,
		));
	}

	/** @return array{TripShare, Trip}|null */
	private function resolve(string $token): ?array {
		if ($token === '') {
			return null;
		}
		$share = $this->shares->findByToken($token);
		if ($share === null) {
			return null;
		}
		$trip = $this->trips->findOwned($share->userId, $share->tripId);
		if ($trip === null || $trip->deleted) {
			return null;
		}
		return [$share, $trip];
	}

	/** @return array{float, float}|null */
	private function ownerHome(string $userId): ?array {
		$state = $this->userStates->find($userId);
		return $state !== null && $state->hasHome() ? [$state->homeLat, $state->homeLon] : null;
	}
}
