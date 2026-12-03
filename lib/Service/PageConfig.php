<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

use OCA\Tripbook\AppInfo\Application;
use OCA\Tripbook\Autofill\AutofillAvailability;
use OCA\Tripbook\ConfigLexicon;
use OCA\Tripbook\Db\UserStateRepository;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\IUserManager;

/**
 * What the web page needs to know before its first request: admin settings that shape the UI
 * and what the instance can do for this user.
 */
final class PageConfig {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly IAppConfig $config,
		private readonly IAppManager $apps,
		private readonly AutofillAvailability $autofill,
		private readonly UserStateRepository $userStates,
		private readonly IUserManager $users,
	) {
	}

	/**
	 * @return array{mapStyleUrl: string, autofillEnabled: bool, aiAvailable: bool, homeSet: bool, donationUrl: ?string, repositoryUrl: string, documentationUrl: string, version: string, photosEnabled: bool, viewerEnabled: bool}
	 */
	public function forUser(string $userId): array {
		$user = $this->users->get($userId);
		return [
			'mapStyleUrl' => $this->config->getValueString(Application::APP_ID, ConfigLexicon::MAP_STYLE_URL, ConfigLexicon::MAP_STYLE_URL_DEFAULT),
			'autofillEnabled' => $this->autofill->isEnabled(),
			'aiAvailable' => $this->autofill->isAiAvailableFor($userId),
			'homeSet' => $this->userStates->find($userId)?->hasHome() === true,
			'donationUrl' => Application::DONATION_URL,
			'repositoryUrl' => Application::REPOSITORY_URL,
			'documentationUrl' => Application::DOCUMENTATION_URL,
			'version' => $this->apps->getAppVersion(Application::APP_ID),
			// Albums of the Photos app are a source of trip photos; the Viewer app shows them.
			'photosEnabled' => $this->apps->isEnabledForUser('photos', $user),
			'viewerEnabled' => $this->apps->isEnabledForUser('viewer', $user),
		];
	}
}
