<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Controller;

use OCA\Tripbook\AppInfo\Application;
use OCA\Tripbook\Exception\UpstreamFailed;
use OCA\Tripbook\ResponseDefinitions;
use OCA\Tripbook\Service\GeocodeService;
use OCA\Tripbook\Service\RestEntities;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;
use OCP\L10N\IFactory;

/**
 * Place search (geocoding) for clients, through the server so that the cache is shared and
 * the external service sees one User-Agent.
 *
 * @psalm-import-type TripbookGeocodeResult from ResponseDefinitions
 * @psalm-import-type TripbookError from ResponseDefinitions
 *
 * @psalm-suppress UnusedClass routed by the framework (#[ApiRoute])
 */
final class GeocodeController extends OCSController {
	public const int MAX_QUERY_LENGTH = 200;

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		IRequest $request,
		private readonly GeocodeService $geocode,
		private readonly IFactory $l10nFactory,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * Search a place by name or address
	 *
	 * Up to 5 results, best first. Results are cached for 30 days; at most 30 requests per
	 * minute and user.
	 *
	 * @param string $q What to search for: 1 to 200 characters
	 * @return DataResponse<Http::STATUS_OK, list<TripbookGeocodeResult>, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_BAD_GATEWAY, TripbookError, array{}>
	 *
	 * 200: The results (empty when nothing was found)
	 * 400: The query is empty or longer than 200 characters
	 * 502: The geocoding service did not answer
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 30, period: 60)]
	#[ApiRoute(verb: 'GET', url: '/api/v1/geocode')]
	public function search(string $q = ''): DataResponse {
		$q = trim($q);
		if ($q === '' || mb_strlen($q) > self::MAX_QUERY_LENGTH) {
			$rule = 'must have 1 to ' . self::MAX_QUERY_LENGTH . ' characters';
			return RestEntities::error(Http::STATUS_BAD_REQUEST, ['q' => $rule]);
		}
		try {
			return new DataResponse($this->geocode->search($q, $this->l10nFactory->findLanguage()));
		} catch (UpstreamFailed) {
			return new DataResponse(['message' => 'The geocoding service is not available', 'errors' => []], Http::STATUS_BAD_GATEWAY);
		}
	}
}
