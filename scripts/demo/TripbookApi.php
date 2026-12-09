<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/** A request to the Tripbook REST API; a failure stops the script with the server's answer. */
final class TripbookApi {
	public function __construct(
		private readonly string $baseUrl,
		private readonly string $user,
		private readonly string $password,
	) {
	}

	/** @return array<string, mixed>|list<array<string, mixed>>|null the `data` of the OCS answer */
	public function send(string $method, string $path, ?array $json = null, ?string $imageBytes = null, ?int $ifMatchVersion = null): ?array {
		$headers = [
			'OCS-APIRequest: true',
			'Accept: application/json',
			'Authorization: Basic ' . base64_encode($this->user . ':' . $this->password),
		];
		if ($ifMatchVersion !== null) {
			$headers[] = 'If-Match: "' . $ifMatchVersion . '"';
		}
		$body = $imageBytes;
		if ($json !== null) {
			$headers[] = 'Content-Type: application/json';
			$body = json_encode($json, JSON_THROW_ON_ERROR);
		} elseif ($imageBytes !== null) {
			$headers[] = 'Content-Type: image/png';
		}
		$context = stream_context_create(['http' => [
			'method' => $method,
			'header' => implode("\r\n", $headers),
			'content' => $body ?? '',
			'ignore_errors' => true,
		]]);
		$url = rtrim($this->baseUrl, '/') . '/ocs/v2.php/apps/tripbook/api/v1/' . ltrim($path, '/');
		$answer = file_get_contents($url, false, $context);
		$status = (int)(explode(' ', $http_response_header[0] ?? '')[1] ?? 0);
		if ($answer === false || $status < 200 || $status >= 300) {
			throw new RuntimeException("$method $path failed with status $status: " . (string)$answer);
		}
		return json_decode($answer, true, 512, JSON_THROW_ON_ERROR)['ocs']['data'];
	}
}
