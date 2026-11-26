<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Autofill;

use OCA\Tripbook\AppInfo\Application;
use OCA\Tripbook\BackgroundJob\RunAutofill;
use OCA\Tripbook\Db\AutofillRequest;
use OCA\Tripbook\Db\AutofillRequestRepository;
use OCA\Tripbook\Exception\NotFound;
use OCA\Tripbook\Service\SearchText;
use OCA\Tripbook\Sync\Uuid;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use Psr\Log\LoggerInterface;

/**
 * "Fill in from the web": a request is stored as running and drafted by a background job
 * (RunAutofill), which records the draft; clients poll it. A finished draft is reused for the
 * same search (ignoring case and spacing) and language for a day.
 */
final class AutofillService {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly AutofillRequestRepository $requests,
		private readonly AutofillPipeline $pipeline,
		private readonly IJobList $jobs,
		private readonly ITimeFactory $time,
		private readonly LoggerInterface $logger,
	) {
	}

	/**
	 * @param string $lang a language code (see LanguageCode::primary())
	 * @return string id of the request: a recent finished one for the same search, or a new one
	 */
	public function start(string $userId, string $query, string $lang): string {
		$query = SearchText::normalize($query);
		$cached = $this->requests->findLatestDone($userId, $query, $lang);
		if ($cached !== null && $this->isFresh($cached)) {
			return $cached->id;
		}

		$request = new AutofillRequest();
		$request->id = Uuid::v7();
		$request->userId = $userId;
		$request->query = $query;
		$request->lang = $lang;
		$request->createdAt = $this->now();
		$this->requests->insert($request);
		$this->jobs->add(RunAutofill::class, ['id' => $request->id]);
		return $request->id;
	}

	/** @throws NotFound unknown or other user's request */
	public function find(string $userId, string $id): AutofillRequest {
		return $this->requests->findOwned($userId, $id) ?? throw new NotFound('Autofill request ' . $id . ' not found');
	}

	/**
	 * Drafts a running request (from the background job). The request ends as done, or as
	 * failed when nothing was found or the pipeline broke; the error is then rethrown.
	 */
	public function run(string $id): void {
		$request = $this->requests->find($id);
		if ($request === null || $request->status !== AutofillRequest::RUNNING) {
			return;
		}
		try {
			$draft = $this->pipeline->draft($request->userId, $request->query, $request->lang);
		} catch (\Throwable $e) {
			$this->finish($request, null);
			throw $e;
		}
		if ($draft === null) {
			$this->logger->info('Autofill found nothing for request {id}', ['app' => Application::APP_ID, 'id' => $id]);
		}
		$this->finish($request, $draft);
	}

	private function finish(AutofillRequest $request, ?Draft $draft): void {
		$request->status = $draft === null ? AutofillRequest::FAILED : AutofillRequest::DONE;
		$request->draft = $draft?->toArray();
		$request->sources = $draft?->sources();
		$this->requests->update($request);
	}

	/** Rows outlive their lifetime until the daily purge. */
	private function isFresh(AutofillRequest $request): bool {
		return $this->time->getTime() - $request->createdAt->getTimestamp() < AutofillRequest::LIFETIME_SECONDS;
	}

	private function now(): \DateTimeImmutable {
		return new \DateTimeImmutable('@' . $this->time->getTime());
	}
}
