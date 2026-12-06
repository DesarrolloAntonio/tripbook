<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Listener;

use OCA\Tripbook\AppInfo\Application;
use OCA\Tripbook\Autofill\AiDrafter;
use OCA\Tripbook\Autofill\AutofillService;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\TaskProcessing\Events\TaskFailedEvent;
use OCP\TaskProcessing\Events\TaskSuccessfulEvent;
use Psr\Log\LoggerInterface;

/**
 * Finishes the autofill request a text generation task of this app was scheduled for (its
 * customId is the request id): with the AI's fields when it succeeded, without them when not.
 *
 * @template-implements IEventListener<TaskSuccessfulEvent|TaskFailedEvent>
 * @psalm-suppress UnusedClass registered in Application::register()
 */
final class AutofillTaskListener implements IEventListener {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly AutofillService $autofill,
		private readonly AiDrafter $ai,
		private readonly LoggerInterface $logger,
	) {
	}

	#[\Override]
	public function handle(Event $event): void {
		if (!$event instanceof TaskSuccessfulEvent && !$event instanceof TaskFailedEvent) {
			return;
		}
		$task = $event->getTask();
		$requestId = $task->getCustomId();
		$userId = $task->getUserId();
		if ($task->getAppId() !== Application::APP_ID || $requestId === null || $requestId === '' || $userId === null) {
			return;
		}
		if ($event instanceof TaskFailedEvent) {
			$this->logger->warning('The autofill text generation task {id} failed: {error}', [
				'app' => Application::APP_ID,
				'id' => $task->getId(),
				'error' => $event->getErrorMessage(),
			]);
			$this->autofill->completeWithAi($userId, $requestId, []);
			return;
		}
		$this->autofill->completeWithAi($userId, $requestId, $this->ai->fieldsOf($task));
	}
}
