<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Controller;

use OCA\Tripbook\AppInfo\Application;
use OCA\Tripbook\Autofill\AutofillAvailability;
use OCA\Tripbook\Autofill\AutofillService;
use OCA\Tripbook\Autofill\LanguageCode;
use OCA\Tripbook\Db\AutofillRequest;
use OCA\Tripbook\Exception\NotFound;
use OCA\Tripbook\ResponseDefinitions;
use OCA\Tripbook\Service\CurrentUser;
use OCA\Tripbook\Service\RestEntities;
use OCA\Tripbook\Service\SearchText;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;
use OCP\L10N\IFactory;

/**
 * "Fill in from the web": drafts a place from its name with OpenStreetMap, Wikipedia,
 * Wikidata, Wikimedia Commons and, when the admin set it up, the instance's AI. Nothing is
 * saved as a place: clients show the draft in their form.
 *
 * @psalm-import-type TripbookAutofill from ResponseDefinitions
 * @psalm-import-type TripbookAutofillStarted from ResponseDefinitions
 * @psalm-import-type TripbookError from ResponseDefinitions
 *
 * @psalm-suppress UnusedClass routed by the framework (#[ApiRoute])
 */
final class AutofillController extends OCSController {
	public const int MAX_QUERY_LENGTH = 200;

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		IRequest $request,
		private readonly AutofillService $autofill,
		private readonly AutofillAvailability $availability,
		private readonly CurrentUser $currentUser,
		private readonly IFactory $l10nFactory,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * Start drafting a place from its name
	 *
	 * The draft is made by background jobs; poll `GET /autofill/{id}`. The same search (ignoring
	 * case and spacing) in the same language within a day gives the running or finished draft
	 * again. At most 20 requests per 10 minutes and user.
	 *
	 * @param string $query Name of the place, optionally with its town: 1 to 200 characters
	 * @param string|null $lang Language of the texts, e.g. "de" or "de_DE"; default the user's language
	 * @return DataResponse<Http::STATUS_ACCEPTED, TripbookAutofillStarted, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_FORBIDDEN, TripbookError, array{}>
	 *
	 * 202: Drafting started (or a running or recent draft is reused); `id` is the draft to poll
	 * 400: The query is empty or too long, or the language is not a language code
	 * 403: The administrator disabled the autofill (`errors.autofill` is "disabled")
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 20, period: 600)]
	#[ApiRoute(verb: 'POST', url: '/api/v1/autofill')]
	public function create(string $query = '', ?string $lang = null): DataResponse {
		if (!$this->availability->isEnabled()) {
			return RestEntities::error(Http::STATUS_FORBIDDEN, ['autofill' => 'disabled']);
		}
		$query = trim($query);
		// Also as it is stored: lowercasing makes some letters longer ("İ" becomes two characters).
		if ($query === '' || max(mb_strlen($query), mb_strlen(SearchText::normalize($query))) > self::MAX_QUERY_LENGTH) {
			return RestEntities::error(Http::STATUS_BAD_REQUEST, ['query' => 'must have 1 to ' . self::MAX_QUERY_LENGTH . ' characters']);
		}
		$language = LanguageCode::primary($lang ?? $this->l10nFactory->findLanguage());
		if ($language === null) {
			return RestEntities::error(Http::STATUS_BAD_REQUEST, ['lang' => 'must be a language code such as "en" or "de_DE"']);
		}
		return new DataResponse(['id' => $this->autofill->start($this->currentUser->id(), $query, $language)], Http::STATUS_ACCEPTED);
	}

	/**
	 * Get a place draft
	 *
	 * While `status` is "running", `draft` is null and `sources` empty; "failed" means that
	 * nothing was found or a service broke. `fieldSources` names where each filled field came
	 * from; `sources` lists the pages used (the AI has no URL).
	 *
	 * @param string $id Draft id
	 * @return DataResponse<Http::STATUS_OK, TripbookAutofill, array{}>|DataResponse<Http::STATUS_NOT_FOUND, TripbookError, array{}>
	 *
	 * 200: The draft and its status
	 * 404: Unknown, expired or other user's draft
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/autofill/{id}')]
	public function show(string $id): DataResponse {
		try {
			$request = $this->autofill->find($this->currentUser->id(), $id);
		} catch (NotFound) {
			return RestEntities::notFound();
		}
		// A running request may hold what was gathered while the AI writes: not a draft yet.
		$finished = $request->status !== AutofillRequest::RUNNING;
		$draft = $finished ? $request->draft : null;
		if ($draft !== null) {
			// json_encode() turns an empty PHP array into [] but the spec says object.
			$draft['fieldSources'] = (object)($draft['fieldSources'] ?? []);
		}
		/** @var TripbookAutofill $data stored by AutofillService in the documented shape */
		$data = ['status' => $request->status, 'draft' => $draft, 'sources' => $finished ? $request->sources ?? [] : []];
		return new DataResponse($data);
	}
}
