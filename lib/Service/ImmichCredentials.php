<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

use OCA\Tripbook\AppInfo\Application;
use OCA\Tripbook\ConfigLexicon;
use OCP\Config\IUserConfig;
use OCP\IAppConfig;
use OCP\Security\ICrypto;

/**
 * Per-user Immich API key storage, encrypted at rest with Nextcloud's instance secret and
 * marked sensitive in IUserConfig/ConfigLexicon. Keys are never returned to the browser or logged.
 */
class ImmichCredentials {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly IUserConfig $config,
		private readonly ICrypto $crypto,
	) {
	}

	public function hasKey(string $userId): bool {
		return $this->getKey($userId) !== null;
	}

	public function getKey(string $userId): ?string {
		$stored = trim($this->config->getValueString($userId, Application::APP_ID, ConfigLexicon::IMMICH_API_KEY, ''));
		if ($stored === '') {
			return null;
		}
		try {
			$plain = trim($this->crypto->decrypt($stored, ''));
			return $plain === '' ? null : $plain;
		} catch (\Throwable) {
			return null;
		}
	}

	public function setKey(string $userId, string $apiKey): void {
		$encrypted = $this->crypto->encrypt(trim($apiKey), '');
		$this->config->setValueString($userId, Application::APP_ID, ConfigLexicon::IMMICH_API_KEY, $encrypted, false, IAppConfig::FLAG_SENSITIVE);
	}

	public function deleteKey(string $userId): void {
		$this->config->deleteUserConfig($userId, Application::APP_ID, ConfigLexicon::IMMICH_API_KEY);
	}
}
