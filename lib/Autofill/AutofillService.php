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
 * (RunAutofill). Without AI the job finishes the draft; with AI it stores what it gathered,
 * schedules a text generation task and AutofillTaskListener finishes the draft once the task
 * ended. Clients poll the request. A running or finished request is reused for the same search
 * (ignoring case and spacing) and language for a day.
 */
final class AutofillService {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly AutofillRequestRepository $requests,
		private readonly AutofillAvailability $availability,
		private readonly AutofillPipeline $pipeline,
		private readonly AiDrafter $ai,
		private readonly IJobList $jobs,
		private readonly ITimeFactory $time,
		private readonly LoggerInterface $logger,
	) {
	}

	/**
	 * @param string $lang a language code (see LanguageCode::primary())
	 * @return string id of the request: a recent running or finished one for the same search, or a new one
	 */
	public function start(string $userId, string $query, string $lang): string {
		$query = SearchText::normalize($query);
		$latest = $this->requests->findLatest($userId, $query, $lang);
		if ($latest !== null && $this->isReusable($latest)) {
			return $latest->id;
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
	 * Drafts a running request (from the background job). Without AI the request ends as done,
	 * or as failed when nothing was found or the pipeline broke (the error is then rethrown).
	 * With AI it stays running with what was gathered until the AI task ended. A request queued
	 * before the admin switched the autofill off fails without any lookup.
	 */
	public function run(string $id): void {
		$request = $this->runningRequest($id);
		if ($request === null) {
			return;
		}
		if (!$this->availability->isEnabled()) {
			$this->save($request, AutofillRequest::FAILED, null);
			return;
		}
		try {
			$gathered = $this->pipeline->draft($request->userId, $request->query, $request->lang);
		} catch (\Throwable $e) {
			$this->save($request, AutofillRequest::FAILED, null);
			throw $e;
		}
		if ($gathered === null) {
			$this->logger->info('Autofill found nothing for request {id}', ['app' => Application::APP_ID, 'id' => $id]);
			$this->save($request, AutofillRequest::FAILED, null);
		} elseif ($gathered->aiPrompt === null) {
			$this->save($request, AutofillRequest::DONE, $gathered->draft);
		} else {
			// Stored before scheduling: a fast provider may answer before scheduleTask() returns.
			$this->save($request, AutofillRequest::RUNNING, $gathered->draft);
			if (!$this->ai->schedule($request->userId, $request->id, $gathered->aiPrompt)) {
				$this->save($request, AutofillRequest::DONE, $gathered->draft);
			}
		}
	}

	/**
	 * Finishes a request that waited for the AI with the fields it drafted ([] when it failed:
	 * the draft is then what the web gave). Only the user the request is of can finish it: a
	 * task of somebody else that names its id is not its answer.
	 *
	 * @param array<string, mixed> $aiFields valid place fields
	 */
	public function completeWithAi(string $userId, string $id, array $aiFields): void {
		$request = $this->runningRequest($id);
		if ($request === null || $request->draft === null || $request->userId !== $userId) {
			return;
		}
		$draft = Draft::restore($request->draft, $request->sources ?? []);
		$draft->fillFromAi($aiFields);
		$this->save($request, AutofillRequest::DONE, $draft);
	}

	/**
	 * Ends the requests that have been running longer than AutofillRequest::RUNNING_TIMEOUT_SECONDS
	 * (a lost job, an AI task that never reported): done with the web draft when there is one,
	 * else failed. Clients poll them, so none may stay running.
	 */
	public function expireStale(): void {
		$cutoff = new \DateTimeImmutable('@' . ($this->time->getTime() - AutofillRequest::RUNNING_TIMEOUT_SECONDS));
		foreach ($this->requests->runningIdsCreatedBefore($cutoff) as $id) {
			$this->expire($id);
		}
	}

	/** Re-reads the request: it may have finished since it was listed. */
	private function expire(string $id): void {
		$request = $this->runningRequest($id);
		if ($request === null) {
			return;
		}
		$this->logger->warning('Autofill request {id} timed out', ['app' => Application::APP_ID, 'id' => $id]);
		if ($request->draft === null) {
			$this->save($request, AutofillRequest::FAILED, null);
		} else {
			$this->completeWithAi($request->userId, $id, []);
		}
	}

	private function runningRequest(string $id): ?AutofillRequest {
		$request = $this->requests->find($id);
		return $request?->status === AutofillRequest::RUNNING ? $request : null;
	}

	/** @param AutofillRequest::RUNNING|AutofillRequest::DONE|AutofillRequest::FAILED $status */
	private function save(AutofillRequest $request, string $status, ?Draft $draft): void {
		// The lookups and the AI take long. A request that ended meanwhile (it timed out) stays
		// as it ended: its client has been told so.
		if ($this->runningRequest($request->id) === null) {
			return;
		}
		$request->status = $status;
		$request->draft = $draft?->toArray();
		$request->sources = $draft?->sources();
		$this->requests->update($request);
	}

	/** A failed or timed out request is tried again; rows outlive their lifetime until the daily purge. */
	private function isReusable(AutofillRequest $request): bool {
		$age = $this->time->getTime() - $request->createdAt->getTimestamp();
		return $request->status !== AutofillRequest::FAILED
			&& $age < AutofillRequest::LIFETIME_SECONDS
			&& ($request->status !== AutofillRequest::RUNNING || $age < AutofillRequest::RUNNING_TIMEOUT_SECONDS);
	}

	private function now(): \DateTimeImmutable {
		return new \DateTimeImmutable('@' . $this->time->getTime());
	}
}
