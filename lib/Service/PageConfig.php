<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

use OCA\Tripbook\AppInfo\Application;
use OCA\Tripbook\ConfigLexicon;
use OCA\Tripbook\Db\UserStateRepository;
use OCP\IAppConfig;
use OCP\TaskProcessing\IManager as ITaskProcessingManager;
use OCP\TaskProcessing\TaskTypes\TextToText;

/**
 * What the web page needs to know before its first request: admin settings that shape the UI
 * and what the instance can do for this user.
 */
final class PageConfig {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly IAppConfig $config,
		private readonly ITaskProcessingManager $taskProcessing,
		private readonly UserStateRepository $userStates,
	) {
	}

	/**
	 * @return array{mapStyleUrl: string, autofillEnabled: bool, aiAvailable: bool, homeSet: bool, donationUrl: string}
	 */
	public function forUser(string $userId): array {
		return [
			'mapStyleUrl' => $this->config->getValueString(Application::APP_ID, ConfigLexicon::MAP_STYLE_URL, ConfigLexicon::MAP_STYLE_URL_DEFAULT),
			'autofillEnabled' => $this->config->getValueBool(Application::APP_ID, ConfigLexicon::AUTOFILL_ENABLED, true),
			'aiAvailable' => $this->aiAvailable($userId),
			'homeSet' => $this->userStates->find($userId)?->homeLat !== null,
			'donationUrl' => Application::DONATION_URL,
		];
	}

	private function aiAvailable(string $userId): bool {
		return $this->config->getValueBool(Application::APP_ID, ConfigLexicon::AUTOFILL_AI_ENABLED, true)
			&& in_array(TextToText::ID, $this->taskProcessing->getAvailableTaskTypeIds(false, $userId), true);
	}
}
