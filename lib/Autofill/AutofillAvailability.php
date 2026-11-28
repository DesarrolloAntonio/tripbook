<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Autofill;

use OCA\Tripbook\AppInfo\Application;
use OCA\Tripbook\ConfigLexicon;
use OCP\IAppConfig;
use OCP\TaskProcessing\IManager as ITaskProcessingManager;
use OCP\TaskProcessing\TaskTypes\TextToText;

/**
 * Whether the admin allows the autofill, and whether it may use the instance's text generation.
 */
final class AutofillAvailability {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly IAppConfig $config,
		private readonly ITaskProcessingManager $taskProcessing,
	) {
	}

	public function isEnabled(): bool {
		return $this->config->getValueBool(Application::APP_ID, ConfigLexicon::AUTOFILL_ENABLED, true);
	}

	/** The autofill is on, the admin allows the AI step and a provider for free text prompts serves this user. */
	public function isAiAvailableFor(string $userId): bool {
		return $this->isEnabled()
			&& $this->config->getValueBool(Application::APP_ID, ConfigLexicon::AUTOFILL_AI_ENABLED, true)
			&& in_array(TextToText::ID, $this->taskProcessing->getAvailableTaskTypeIds(false, $userId), true);
	}
}
