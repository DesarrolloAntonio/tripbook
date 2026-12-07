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
use OCA\Tripbook\Service\PublicTripReader;
use OCA\Tripbook\Service\ServiceUrl;
use OCA\Tripbook\Service\StopPositions;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\OpenAPI;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\Http\FileDisplayResponse;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\IAppConfig;
use OCP\IRequest;

/**
 * Unauthenticated public read-only view of a shared trip, its photo previews and its route.
 *
 * @psalm-suppress UnusedClass routed by the framework (#[FrontpageRoute], #[Route])
 */
#[OpenAPI(scope: OpenAPI::SCOPE_IGNORE)]
final class PublicTripController extends Controller {
	private const int MAX_PREVIEW_PX = 2048;

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		IRequest $request,
		private readonly PublicTripReader $reader,
		private readonly IInitialState $initialState,
		private readonly IAppConfig $config,
		private readonly MapCsp $mapCsp,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	// NoCSRFRequired + PublicPage: read-only public share page accessible without login.
	#[PublicPage]
	#[NoCSRFRequired]
	#[FrontpageRoute(verb: 'GET', url: '/s/{token}')]
	public function show(string $token): TemplateResponse {
		$trip = $this->reader->read($token);
		$mapStyleUrl = ServiceUrl::of($this->config, ConfigLexicon::MAP_STYLE_URL, ConfigLexicon::MAP_STYLE_URL_DEFAULT);
		$this->initialState->provideInitialState('publicTrip', [
			'trip' => $trip,
			'mapStyleUrl' => $mapStyleUrl,
		]);

		$response = new TemplateResponse(Application::APP_ID, 'public', [], TemplateResponse::RENDER_AS_PUBLIC);
		if ($trip === null) {
			$response->setStatus(Http::STATUS_NOT_FOUND);
		}
		$response->setContentSecurityPolicy($this->mapCsp->build());
		return $response;
	}

	#[PublicPage]
	#[NoCSRFRequired]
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
	#[FrontpageRoute(verb: 'GET', url: '/s/{token}/gpx')]
	public function gpx(string $token): DataDownloadResponse|DataResponse {
		$exported = $this->reader->gpx($token);
		return $exported === null
			? new DataResponse(['error' => 'Not found'], Http::STATUS_NOT_FOUND)
			: new DataDownloadResponse($exported['xml'], $exported['filename'], GpxExporter::CONTENT_TYPE);
	}
}
