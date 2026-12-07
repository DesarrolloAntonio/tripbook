<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Controller;

use OCA\Tripbook\AppInfo\Application;
use OCA\Tripbook\Service\CurrentUser;
use OCA\Tripbook\Service\MapCsp;
use OCA\Tripbook\Service\PageConfig;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\OpenAPI;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\IRequest;

/**
 * The single-page web interface; the front end router decides what each URL shows.
 *
 * @psalm-suppress UnusedClass routed by the framework (#[FrontpageRoute])
 */
#[OpenAPI(scope: OpenAPI::SCOPE_IGNORE)]
final class PageController extends Controller {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		IRequest $request,
		private readonly CurrentUser $currentUser,
		private readonly IInitialState $initialState,
		private readonly PageConfig $pageConfig,
		private readonly MapCsp $mapCsp,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	// NoCSRFRequired: a GET that only renders the page (the Nextcloud convention for page routes).
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[FrontpageRoute(verb: 'GET', url: '/')]
	#[FrontpageRoute(verb: 'GET', url: '/map', postfix: 'map')]
	#[FrontpageRoute(verb: 'GET', url: '/map/place/{id}', postfix: 'map_place')]
	#[FrontpageRoute(verb: 'GET', url: '/map/place/{id}/edit', postfix: 'map_place_edit')]
	#[FrontpageRoute(verb: 'GET', url: '/place/{id}', postfix: 'place')]
	#[FrontpageRoute(verb: 'GET', url: '/place/{id}/edit', postfix: 'place_edit')]
	#[FrontpageRoute(verb: 'GET', url: '/collection/{collectionId}', postfix: 'collection')]
	#[FrontpageRoute(verb: 'GET', url: '/collection/{collectionId}/place/{id}', postfix: 'collection_place')]
	#[FrontpageRoute(verb: 'GET', url: '/collection/{collectionId}/place/{id}/edit', postfix: 'collection_place_edit')]
	#[FrontpageRoute(verb: 'GET', url: '/trips', postfix: 'trips')]
	#[FrontpageRoute(verb: 'GET', url: '/trip/{tripId}', postfix: 'trip')]
	public function index(): TemplateResponse {
		$this->initialState->provideInitialState('config', $this->pageConfig->forUser($this->currentUser->id()));

		$response = new TemplateResponse(Application::APP_ID, 'main');
		$response->setContentSecurityPolicy($this->mapCsp->build());
		return $response;
	}
}
