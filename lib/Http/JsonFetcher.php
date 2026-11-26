<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Http;

use OCA\Tripbook\AppInfo\Application;
use OCP\App\IAppManager;
use OCP\Http\Client\IClientService;
use Psr\Log\LoggerInterface;

/**
 * The one place that talks to external services: GET with the app's User-Agent and a 10 s
 * timeout through IClientService, decoded as JSON. Any failure gives null.
 *
 * Never pass a URL whose host comes from a user. Whether local addresses are reachable is
 * chosen by the method: only services configured by an admin may be local.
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
	 * For the OSRM and Nominatim base URLs, which only an admin can configure and which are
	 * often self-hosted on the local network. Users never choose the host, so allowing local
	 * addresses opens no SSRF path.
	 *
	 * @param array<string, string> $headers
	 * @return array<array-key, mixed>|null
	 */
	public function getFromConfiguredService(string $url, array $headers = []): ?array {
		return $this->fetch($url, $headers, true);
	}

	/**
	 * For fixed public hosts (Wikimedia): local addresses stay blocked.
	 *
	 * @param array<string, string> $headers
	 * @return array<array-key, mixed>|null
	 */
	public function getFromPublicService(string $url, array $headers = []): ?array {
		return $this->fetch($url, $headers, false);
	}

	/**
	 * @param array<string, string> $headers
	 * @return array<array-key, mixed>|null
	 */
	private function fetch(string $url, array $headers, bool $allowLocalAddress): ?array {
		try {
			$response = $this->clients->newClient()->get($url, [
				'timeout' => self::TIMEOUT_SECONDS,
				'nextcloud' => ['allow_local_address' => $allowLocalAddress],
				'headers' => ['User-Agent' => 'Tripbook-Nextcloud-App/' . $this->apps->getAppVersion(Application::APP_ID), ...$headers],
			]);
			if ($response->getStatusCode() !== 200) {
				return null;
			}
			/** @var mixed $decoded */
			$decoded = json_decode((string)$response->getBody(), true, 16);
			return is_array($decoded) ? $decoded : null;
		} catch (\Throwable $e) {
			// Neither the message nor the exception object: Guzzle puts the whole URL in them, and
			// the URL holds what the user searched for or their home coordinates.
			$this->logger->warning('Request to an external service failed: {error}', [
				'app' => Application::APP_ID,
				'error' => self::describe($e),
			]);
			return null;
		}
	}

	/** Class and HTTP status only. */
	private static function describe(\Throwable $e): string {
		$status = self::statusOf($e);
		return $e::class . ($status === null ? '' : ' (HTTP ' . $status . ')');
	}

	private static function statusOf(\Throwable $e): ?int {
		if (!method_exists($e, 'getResponse')) {
			return null;
		}
		/** @var mixed $response */
		$response = $e->getResponse();
		return is_object($response) && method_exists($response, 'getStatusCode') ? (int)$response->getStatusCode() : null;
	}
}
