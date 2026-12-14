<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Http;

use OCA\Tripbook\Exception\TooLarge;
use OCA\Tripbook\Exception\UnreadableStream;
use OCA\Tripbook\Exception\UpstreamFailed;
use OCA\Tripbook\Service\BoundedStream;
use OCP\App\IAppManager;
use OCP\Http\Client\IClientService;

/**
 * Downloads a file from a public host into a temporary stream, with a size limit.
 *
 * The caller vets the URL's host. Local addresses stay blocked and redirects are not followed,
 * so the request cannot be steered to another host.
 */
final class FileDownloader {
	public const int TIMEOUT_SECONDS = 30;

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly IClientService $clients,
		private readonly IAppManager $apps,
	) {
	}

	/**
	 * @return resource the content, rewound; the caller closes it
	 * @throws TooLarge when the file is larger than $maxBytes (declared or actual)
	 * @throws UpstreamFailed when the host does not answer 200 with a body
	 */
	public function download(string $url, int $maxBytes) {
		return $this->fetch($url, $maxBytes, [], false)['stream'];
	}

	/**
	 * Downloads a file from an admin-configured service (which may live on the local network),
	 * without following redirects so auth headers are never forwarded elsewhere.
	 *
	 * @param array<string, string> $headers
	 * @return array{stream: resource, mime: string}
	 * @throws TooLarge when the file is larger than $maxBytes (declared or actual)
	 * @throws UpstreamFailed when the host does not answer 200 with a body
	 */
	public function downloadFromConfiguredService(string $url, int $maxBytes, array $headers = []): array {
		return $this->fetch($url, $maxBytes, $headers, true);
	}

	/**
	 * @param array<string, string> $headers
	 * @return array{stream: resource, mime: string}
	 * @throws TooLarge
	 * @throws UpstreamFailed
	 */
	private function fetch(string $url, int $maxBytes, array $headers, bool $allowLocalAddress): array {
		try {
			$response = $this->clients->newClient()->get($url, [
				'stream' => true,
				'timeout' => self::TIMEOUT_SECONDS,
				'allow_redirects' => false,
				'nextcloud' => ['allow_local_address' => $allowLocalAddress],
				'headers' => ['User-Agent' => UserAgent::of($this->apps), ...$headers],
			]);
		} catch (\Throwable $e) {
			throw new UpstreamFailed('The download failed: ' . $e::class, 0, $e);
		}
		$body = $response->getBody();
		try {
			if ($response->getStatusCode() !== 200 || !is_resource($body)) {
				throw new UpstreamFailed('The download answered HTTP ' . $response->getStatusCode());
			}
			$declared = $response->getHeader('Content-Length');
			if (is_numeric($declared) && (int)$declared > $maxBytes) {
				throw new TooLarge('Declared ' . $declared . ' bytes, more than ' . $maxBytes);
			}
			$rawMime = strtolower(trim(explode(';', $response->getHeader('Content-Type'))[0]));
			try {
				$stream = BoundedStream::copy($body, $maxBytes);
			} catch (UnreadableStream $e) {
				throw new UpstreamFailed('The download was cut off', 0, $e);
			}
			return ['stream' => $stream, 'mime' => $rawMime];
		} finally {
			if (is_resource($body)) {
				fclose($body);
			}
		}
	}
}
