<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Controller;

use OCA\Tripbook\AppInfo\Application;
use OCA\Tripbook\ResponseDefinitions;
use OCA\Tripbook\Service\CurrentUser;
use OCA\Tripbook\Service\PlaceStatistics;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;

/**
 * Counts of the user's places, for the filter badges of the web UI.
 *
 * @psalm-import-type TripbookStats from ResponseDefinitions
 *
 * @psalm-suppress UnusedClass routed by the framework (#[ApiRoute])
 */
final class StatsController extends OCSController {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		IRequest $request,
		private readonly CurrentUser $currentUser,
		private readonly PlaceStatistics $statistics,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * Get the place counts
	 *
	 * Live places of the user in total, by status, by category and by collection (collection
	 * id to number of places in it).
	 *
	 * @return DataResponse<Http::STATUS_OK, TripbookStats, array{}>
	 *
	 * 200: The counts
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/stats')]
	public function show(): DataResponse {
		$stats = $this->statistics->forUser($this->currentUser->id());
		// json_encode() turns an empty PHP array into [] but the spec says object.
		/** @var TripbookStats $data the maps are objects on the wire, as documented */
		$data = [
			'all' => $stats['all'],
			'planned' => $stats['planned'],
			'visited' => $stats['visited'],
			'categories' => (object)$stats['categories'],
			'collections' => (object)$stats['collections'],
		];
		return new DataResponse($data);
	}
}
