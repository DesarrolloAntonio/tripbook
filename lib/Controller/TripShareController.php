<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Controller;

use OCA\Tripbook\AppInfo\Application;
use OCA\Tripbook\Exception\NotFound;
use OCA\Tripbook\ResponseDefinitions;
use OCA\Tripbook\Service\CurrentUser;
use OCA\Tripbook\Service\RestEntities;
use OCA\Tripbook\Service\TripShares;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;

/**
 * REST API for managing the revocable public share link of a trip.
 *
 * @psalm-import-type TripbookTripShare from ResponseDefinitions
 * @psalm-import-type TripbookError from ResponseDefinitions
 *
 * @psalm-suppress UnusedClass routed by the framework (#[ApiRoute])
 */
final class TripShareController extends OCSController {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		IRequest $request,
		private readonly CurrentUser $currentUser,
		private readonly TripShares $shares,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * Get the public share link of a trip
	 *
	 * @param string $id Trip id
	 * @return DataResponse<Http::STATUS_OK, ?TripbookTripShare, array{}>|DataResponse<Http::STATUS_NOT_FOUND, TripbookError, array{}>
	 *
	 * 200: The active share link, or null when the trip is not shared
	 * 404: Unknown, deleted or other user's trip
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/trips/{id}/share')]
	public function show(string $id): DataResponse {
		try {
			return new DataResponse($this->shares->of($this->currentUser->id(), $id));
		} catch (NotFound) {
			return RestEntities::notFound();
		}
	}

	/**
	 * Create a public share link for a trip
	 *
	 * If the trip already has a share link, updates its visibility options and returns it.
	 *
	 * @param string $id Trip id
	 * @param ?bool $showMap Show the map and road route
	 * @param ?bool $showFigures Show the figures row (days, distance, stops, photos)
	 * @param ?bool $showDays Show the day-by-day timeline
	 * @param ?bool $showNotes Show trip, day and stop notes
	 * @param ?bool $showPhotos Show photos and cover
	 * @return DataResponse<Http::STATUS_OK, TripbookTripShare, array{}>|DataResponse<Http::STATUS_NOT_FOUND, TripbookError, array{}>
	 *
	 * 200: The active public share link
	 * 404: Unknown, deleted or other user's trip
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/v1/trips/{id}/share')]
	public function create(
		string $id,
		?bool $showMap = null,
		?bool $showFigures = null,
		?bool $showDays = null,
		?bool $showNotes = null,
		?bool $showPhotos = null,
	): DataResponse {
		try {
			return new DataResponse($this->shares->create(
				$this->currentUser->id(),
				$id,
				self::options($showMap, $showFigures, $showDays, $showNotes, $showPhotos),
			));
		} catch (NotFound) {
			return RestEntities::notFound();
		}
	}

	/**
	 * Update visibility options or regenerate the public share link of a trip
	 *
	 * @param string $id Trip id
	 * @param ?bool $showMap Show the map and road route
	 * @param ?bool $showFigures Show the figures row
	 * @param ?bool $showDays Show the day-by-day timeline
	 * @param ?bool $showNotes Show trip, day and stop notes
	 * @param ?bool $showPhotos Show photos and cover
	 * @param bool $regenerate Issue a new token, invalidating the previous URL
	 * @return DataResponse<Http::STATUS_OK, TripbookTripShare, array{}>|DataResponse<Http::STATUS_NOT_FOUND, TripbookError, array{}>
	 *
	 * 200: The updated public share link
	 * 404: Unknown, deleted, unshared or other user's trip
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'PUT', url: '/api/v1/trips/{id}/share')]
	public function update(
		string $id,
		?bool $showMap = null,
		?bool $showFigures = null,
		?bool $showDays = null,
		?bool $showNotes = null,
		?bool $showPhotos = null,
		bool $regenerate = false,
	): DataResponse {
		try {
			return new DataResponse($this->shares->update(
				$this->currentUser->id(),
				$id,
				self::options($showMap, $showFigures, $showDays, $showNotes, $showPhotos),
				$regenerate,
			));
		} catch (NotFound) {
			return RestEntities::notFound();
		}
	}

	/**
	 * Revoke the public share link of a trip
	 *
	 * @param string $id Trip id
	 * @return DataResponse<Http::STATUS_OK, array{revoked: bool}, array{}>|DataResponse<Http::STATUS_NOT_FOUND, TripbookError, array{}>
	 *
	 * 200: Share revoked (or already unshared)
	 * 404: Unknown, deleted or other user's trip
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'DELETE', url: '/api/v1/trips/{id}/share')]
	public function destroy(string $id): DataResponse {
		try {
			$this->shares->revoke($this->currentUser->id(), $id);
		} catch (NotFound) {
			return RestEntities::notFound();
		}
		return new DataResponse(['revoked' => true]);
	}

	/**
	 * @return array{showMap?: bool, showFigures?: bool, showDays?: bool, showNotes?: bool, showPhotos?: bool}
	 */
	private static function options(?bool $showMap, ?bool $showFigures, ?bool $showDays, ?bool $showNotes, ?bool $showPhotos): array {
		$options = [];
		if ($showMap !== null) {
			$options['showMap'] = $showMap;
		}
		if ($showFigures !== null) {
			$options['showFigures'] = $showFigures;
		}
		if ($showDays !== null) {
			$options['showDays'] = $showDays;
		}
		if ($showNotes !== null) {
			$options['showNotes'] = $showNotes;
		}
		if ($showPhotos !== null) {
			$options['showPhotos'] = $showPhotos;
		}
		return $options;
	}
}
