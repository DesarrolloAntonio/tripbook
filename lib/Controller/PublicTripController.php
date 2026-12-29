<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Controller;

use OCA\Tripbook\AppInfo\Application;
use OCA\Tripbook\ConfigLexicon;
use OCA\Tripbook\Exception\NotFound;
use OCA\Tripbook\Service\GpxExporter;
use OCA\Tripbook\Service\MapCsp;
use OCA\Tripbook\Service\PublicTripProjector;
use OCA\Tripbook\Service\PublicTripReader;
use OCA\Tripbook\Service\ServiceUrl;
use OCA\Tripbook\Service\StopPositions;
use OCA\Tripbook\Service\TripSummary;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\OpenAPI;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\Http\FileDisplayResponse;
use OCP\AppFramework\Http\Template\PublicTemplateResponse;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\IAppConfig;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\Util;

/**
 * Unauthenticated public read-only view of a shared trip, its photo previews and its route.
 *
 * @psalm-import-type TripbookPublicTrip from PublicTripProjector
 *
 * @psalm-suppress UnusedClass routed by the framework (#[FrontpageRoute], #[Route])
 */
#[OpenAPI(scope: OpenAPI::SCOPE_IGNORE)]
final class PublicTripController extends Controller {
	private const int MAX_PREVIEW_PX = 2048;
	private const int OG_IMAGE_WIDTH = 1200;
	private const int OG_IMAGE_HEIGHT = 630;
	private const string SHOW_ROUTE = 'tripbook.publictrip.show';
	private const string PHOTO_PREVIEW_ROUTE = 'tripbook.publictrip.photopreview';

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		IRequest $request,
		private readonly PublicTripReader $reader,
		private readonly IInitialState $initialState,
		private readonly IAppConfig $config,
		private readonly MapCsp $mapCsp,
		private readonly IURLGenerator $urls,
		private readonly TripSummary $summary,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	// NoCSRFRequired + PublicPage: read-only public share page accessible without login.
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 60, period: 60)]
	#[FrontpageRoute(verb: 'GET', url: '/s/{token}')]
	public function show(string $token): TemplateResponse {
		$trip = $this->reader->read($token);
		$mapStyleUrl = ServiceUrl::of($this->config, ConfigLexicon::MAP_STYLE_URL, ConfigLexicon::MAP_STYLE_URL_DEFAULT);
		$this->initialState->provideInitialState('publicTrip', [
			'trip' => $trip,
			'mapStyleUrl' => $mapStyleUrl,
		]);

		$status = $trip === null ? Http::STATUS_NOT_FOUND : Http::STATUS_OK;
		$params = $trip === null ? [] : ['pageTitle' => $trip['name']];
		$response = new PublicTemplateResponse(Application::APP_ID, 'public', $params, $status);
		if ($trip !== null) {
			$response->setHeaderTitle($trip['name']);
			$this->addOpenGraphHeaders($trip);
		}
		$response->setContentSecurityPolicy($this->mapCsp->build());
		$response->addHeader('Referrer-Policy', 'no-referrer');
		return $response;
	}

	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 600, period: 60)]
	#[FrontpageRoute(verb: 'GET', url: '/s/{token}/photos/{photoId}/preview')]
	public function photoPreview(string $token, string $photoId, int $x = 512, int $y = 512): FileDisplayResponse|DataResponse {
		$width = max(1, min(self::MAX_PREVIEW_PX, $x));
		$height = max(1, min(self::MAX_PREVIEW_PX, $y));
		try {
			$preview = $this->reader->preview($token, $photoId, $width, $height);
		} catch (NotFound) {
			return new DataResponse(['error' => 'Not found'], Http::STATUS_NOT_FOUND);
		}
		return new FileDisplayResponse($preview, Http::STATUS_OK, [
			'Content-Type' => $preview->getMimeType(),
			'Cache-Control' => 'private, max-age=3600',
		]);
	}

	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 60, period: 60)]
	#[FrontpageRoute(verb: 'GET', url: '/s/{token}/route')]
	public function route(string $token, ?string $day = null): DataResponse {
		if ($day !== null && $day !== StopPositions::UNDATED && preg_match('/^\d{4}-\d{2}-\d{2}\z/', $day) !== 1) {
			return new DataResponse(['error' => 'Invalid day'], Http::STATUS_BAD_REQUEST);
		}
		$route = $this->reader->route($token, $day);
		return $route === null
			? new DataResponse(['error' => 'Not found'], Http::STATUS_NOT_FOUND)
			: new DataResponse($route);
	}

	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 30, period: 60)]
	#[FrontpageRoute(verb: 'GET', url: '/s/{token}/gpx')]
	public function gpx(string $token): DataDownloadResponse|DataResponse {
		$exported = $this->reader->gpx($token);
		return $exported === null
			? new DataResponse(['error' => 'Not found'], Http::STATUS_NOT_FOUND)
			: new DataDownloadResponse($exported['xml'], $exported['filename'], GpxExporter::CONTENT_TYPE);
	}

	/** @param TripbookPublicTrip $trip */
	private function addOpenGraphHeaders(array $trip): void {
		$url = $this->urls->linkToRouteAbsolute(self::SHOW_ROUTE, ['token' => $trip['token']]);
		Util::addHeader('meta', ['property' => 'og:type', 'content' => 'website']);
		Util::addHeader('meta', ['property' => 'og:title', 'content' => $trip['name']]);
		Util::addHeader('meta', ['property' => 'og:url', 'content' => $url]);

		$description = $this->openGraphDescription($trip);
		if ($description !== '') {
			Util::addHeader('meta', ['property' => 'og:description', 'content' => $description]);
		}
		if ($trip['showPhotos'] && $trip['coverPhotoId'] !== null) {
			$imageUrl = $this->urls->linkToRouteAbsolute(self::PHOTO_PREVIEW_ROUTE, [
				'token' => $trip['token'],
				'photoId' => $trip['coverPhotoId'],
				'x' => self::OG_IMAGE_WIDTH,
				'y' => self::OG_IMAGE_HEIGHT,
			]);
			Util::addHeader('meta', ['property' => 'og:image', 'content' => $imageUrl]);
		}
	}

	/** @param TripbookPublicTrip $trip */
	private function openGraphDescription(array $trip): string {
		$dates = [];
		foreach ($trip['photos'] as $photo) {
			if ($photo['takenAt'] !== null) {
				$dates[] = substr($photo['takenAt'], 0, 10);
			}
		}
		foreach ($trip['stops'] as $stop) {
			if ($stop['date'] !== null) {
				$dates[] = $stop['date'];
			}
		}
		sort($dates);
		$start = $trip['startDate'] ?? ($dates[0] ?? null);
		$end = $trip['endDate'] ?? ($dates === [] ? null : $dates[count($dates) - 1]);
		$dateRange = $this->summary->formatDateRange($start, $end);
		$stopCount = $trip['showFigures'] && $trip['figures'] !== null
			? $trip['figures']['stops']
			: ($trip['showDays'] ? count($trip['stops']) : 0);
		$photoCount = $trip['showPhotos']
			? ($trip['showFigures'] && $trip['figures'] !== null ? $trip['figures']['photos'] : count($trip['photos']))
			: 0;
		return $this->summary->line($dateRange, $stopCount, $photoCount, false);
	}
}
