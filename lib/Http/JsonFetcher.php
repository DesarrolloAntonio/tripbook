<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Http;

use OCA\Tripbook\AppInfo\Application;
use OCP\App\IAppManager;
use OCP\AppFramework\Http;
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
	 * For admin-configured base URLs (OSRM, Nominatim, Immich), which are often self-hosted on
	 * the local network. Users never choose the host, so allowing local addresses opens no SSRF path.
	 *
	 * @param array<string, string> $headers
	 * @param list<int> $answers HTTP statuses whose body is an answer; any other gives null
	 * @return array<array-key, mixed>|null
	 */
	public function getFromConfiguredService(string $url, array $headers = [], array $answers = [Http::STATUS_OK], bool $allowRedirects = true): ?array {
		return $this->request('GET', $url, null, $headers, true, $answers, $allowRedirects);
	}

	/**
	 * Sends a GET to an admin-configured service and returns the raw HTTP status and decoded JSON
	 * body (or null on transport error) so callers can distinguish 404 from 5xx/unreachable.
	 *
	 * @param array<string, string> $headers
	 * @return array{status: int, data: array<array-key, mixed>|null}|null
	 */
	public function getWithStatusFromConfiguredService(string $url, array $headers = [], bool $allowRedirects = false): ?array {
		try {
			$client = $this->clients->newClient();
			$response = $client->get($url, [
				'timeout' => self::TIMEOUT_SECONDS,
				'allow_redirects' => $allowRedirects,
				'nextcloud' => ['allow_local_address' => true],
				'headers' => ['User-Agent' => UserAgent::of($this->apps), ...$headers],
				'http_errors' => false,
			]);
			/** @var mixed $decoded */
			$decoded = json_decode((string)$response->getBody(), true, 16);
			return [
				'status' => $response->getStatusCode(),
				'data' => is_array($decoded) ? $decoded : null,
			];
		} catch (\Throwable $e) {
			$this->logFailure(self::describe($e));
			return null;
		}
	}

	/**
	 * JSON POST to an admin-configured service (e.g. Immich metadata search). Redirects are
	 * disabled so credentials in headers can never be forwarded to another host.
	 *
	 * @param array<string, mixed> $body
	 * @param array<string, string> $headers
	 * @param list<int> $answers
	 * @return array<array-key, mixed>|null
	 */
	public function postToConfiguredService(string $url, array $body, array $headers = [], array $answers = [Http::STATUS_OK]): ?array {
		return $this->request('POST', $url, $body, $headers, true, $answers, false);
	}

	/**
	 * Sends a JSON POST or PUT to an admin-configured service and returns the raw HTTP status and
	 * decoded JSON body (or null on transport error) so callers can distinguish 403 from 5xx.
	 *
	 * @param 'POST'|'PUT' $method
	 * @param array<string, mixed> $body
	 * @param array<string, string> $headers
	 * @return array{status: int, data: array<array-key, mixed>|null}|null
	 */
	public function sendToConfiguredService(string $method, string $url, array $body, array $headers = []): ?array {
		try {
			$options = [
				'timeout' => self::TIMEOUT_SECONDS,
				'allow_redirects' => false,
				'nextcloud' => ['allow_local_address' => true],
				'headers' => ['User-Agent' => UserAgent::of($this->apps), ...$headers],
				'json' => $body,
				'http_errors' => false,
			];
			$client = $this->clients->newClient();
			$response = $method === 'PUT'
				? $client->put($url, $options)
				: $client->post($url, $options);
			/** @var mixed $decoded */
			$decoded = json_decode((string)$response->getBody(), true, 16);
			return [
				'status' => $response->getStatusCode(),
				'data' => is_array($decoded) ? $decoded : null,
			];
		} catch (\Throwable $e) {
			$this->logFailure(self::describe($e));
			return null;
		}
	}

	/**
	 * Sends a multipart/form-data POST to an admin-configured service (e.g. Immich asset upload)
	 * with redirects disabled and returns the HTTP status and decoded JSON body.
	 *
	 * @param list<array{name: string, contents: mixed, filename?: string, headers?: array<string, string>}> $multipart
	 * @param array<string, string> $headers
	 * @return array{status: int, data: array<array-key, mixed>|null}|null
	 */
	public function postMultipartToConfiguredService(string $url, array $multipart, array $headers = [], int $timeoutSeconds = 60): ?array {
		try {
			$client = $this->clients->newClient();
			$response = $client->post($url, [
				'timeout' => $timeoutSeconds,
				'allow_redirects' => false,
				'nextcloud' => ['allow_local_address' => true],
				'headers' => ['User-Agent' => UserAgent::of($this->apps), ...$headers],
				'multipart' => $multipart,
				'http_errors' => false,
			]);
			/** @var mixed $decoded */
			$decoded = json_decode((string)$response->getBody(), true, 16);
			return [
				'status' => $response->getStatusCode(),
				'data' => is_array($decoded) ? $decoded : null,
			];
		} catch (\Throwable $e) {
			$this->logFailure(self::describe($e));
			return null;
		}
	}

	/**
	 * For fixed public hosts (Wikimedia): local addresses stay blocked.
	 *
	 * @param array<string, string> $headers
	 * @return array<array-key, mixed>|null
	 */
	public function getFromPublicService(string $url, array $headers = []): ?array {
		return $this->request('GET', $url, null, $headers, false, [Http::STATUS_OK], true);
	}

	/**
	 * @param 'GET'|'POST' $method
	 * @param array<string, mixed>|null $body
	 * @param array<string, string> $headers
	 * @param list<int> $answers
	 * @return array<array-key, mixed>|null
	 */
	private function request(string $method, string $url, ?array $body, array $headers, bool $allowLocalAddress, array $answers, bool $allowRedirects): ?array {
		try {
			$options = [
				'timeout' => self::TIMEOUT_SECONDS,
				'allow_redirects' => $allowRedirects,
				'nextcloud' => ['allow_local_address' => $allowLocalAddress],
				'headers' => ['User-Agent' => UserAgent::of($this->apps), ...$headers],
				// The status is read here: some services answer in the body of an error.
				'http_errors' => false,
			];
			if ($body !== null) {
				$options['json'] = $body;
			}
			$client = $this->clients->newClient();
			$response = $method === 'POST'
				? $client->post($url, $options)
				: $client->get($url, $options);
			if (!in_array($response->getStatusCode(), $answers, true)) {
				$this->logFailure('HTTP ' . $response->getStatusCode());
				return null;
			}
			/** @var mixed $decoded */
			$decoded = json_decode((string)$response->getBody(), true, 16);
			return is_array($decoded) ? $decoded : null;
		} catch (\Throwable $e) {
			// Neither the message nor the exception object: Guzzle puts the whole URL in them, and
			// the URL holds what the user searched for or their home coordinates.
			$this->logFailure(self::describe($e));
			return null;
		}
	}

	private function logFailure(string $error): void {
		$this->logger->warning('Request to an external service failed: {error}', ['app' => Application::APP_ID, 'error' => $error]);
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
