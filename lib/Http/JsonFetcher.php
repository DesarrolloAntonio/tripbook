<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Viajes contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Viajes\Http;

use OCA\Viajes\AppInfo\Application;
use OCP\App\IAppManager;
use OCP\Http\Client\IClientService;
use Psr\Log\LoggerInterface;

/**
 * The one place that talks to external services: GET with the app's User-Agent and a 10 s
 * timeout through IClientService, decoded as JSON. Any failure gives null.
 */
class JsonFetcher {
	public const int TIMEOUT_SECONDS = 10;

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly IClientService $clients,
		private readonly IAppManager $apps,
		private readonly LoggerInterface $logger,
	) {
	}

	/**
	 * @param array<string, string> $headers
	 * @return array<array-key, mixed>|null
	 */
	public function get(string $url, array $headers = []): ?array {
		try {
			$response = $this->clients->newClient()->get($url, [
				'timeout' => self::TIMEOUT_SECONDS,
				'headers' => ['User-Agent' => 'Viajes-Nextcloud-App/' . $this->apps->getAppVersion(Application::APP_ID), ...$headers],
			]);
			if ($response->getStatusCode() !== 200) {
				return null;
			}
			/** @var mixed $decoded */
			$decoded = json_decode((string)$response->getBody(), true, 16);
			return is_array($decoded) ? $decoded : null;
		} catch (\Throwable $e) {
			// Never log the URL's query: it can contain what the user searched for.
			$this->logger->warning('Request to an external service failed: {message}', [
				'app' => Application::APP_ID,
				'message' => $e->getMessage(),
				'exception' => $e,
			]);
			return null;
		}
	}
}
