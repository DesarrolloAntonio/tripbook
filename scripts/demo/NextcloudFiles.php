<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/** Minimal Nextcloud WebDAV client to upload demo trip photos into the user's Files. */
final class NextcloudFiles {
	public function __construct(
		private readonly string $baseUrl,
		private readonly string $user,
		private readonly string $password,
	) {
	}

	/** Ensures a folder path (relative to the user's root, e.g. "Tripbook Demo/Alps") exists. */
	public function ensureFolder(string $relativePath): void {
		$built = '';
		foreach (explode('/', trim($relativePath, '/')) as $segment) {
			$built = $built === '' ? $segment : "$built/$segment";
			[$status, $body] = $this->request('MKCOL', $built);
			if ($status !== 201 && $status !== 405) {
				throw new RuntimeException("MKCOL $built failed with status $status: $body");
			}
		}
	}

	/** Uploads a file at the given relative path, creating or replacing its content. */
	public function uploadFile(string $relativePath, string $bytes, string $contentType = 'image/jpeg'): void {
		[$status, $body] = $this->request('PUT', $relativePath, $bytes, ["Content-Type: $contentType"]);
		if ($status < 200 || $status >= 300) {
			throw new RuntimeException("PUT $relativePath failed with status $status: $body");
		}
	}

	/** Returns Nextcloud's numeric file id of a folder or file. */
	public function fileId(string $relativePath): int {
		$propfind = '<?xml version="1.0"?><d:propfind xmlns:d="DAV:" xmlns:oc="http://owncloud.org/ns"><d:prop><oc:fileid/></d:prop></d:propfind>';
		[$status, $body] = $this->request('PROPFIND', $relativePath, $propfind, [
			'Depth: 0',
			'Content-Type: application/xml',
		]);
		if ($status !== 207 || preg_match('/<oc:fileid>(\d+)<\/oc:fileid>/', $body, $match) !== 1) {
			throw new RuntimeException("PROPFIND $relativePath failed with status $status: $body");
		}
		return (int)$match[1];
	}

	/**
	 * @param list<string> $extraHeaders
	 * @return array{int, string}
	 */
	private function request(string $method, string $relativePath, string $body = '', array $extraHeaders = []): array {
		$headers = [
			'Authorization: Basic ' . base64_encode($this->user . ':' . $this->password),
			...$extraHeaders,
		];
		$encoded = implode('/', array_map(rawurlencode(...), explode('/', trim($relativePath, '/'))));
		$url = rtrim($this->baseUrl, '/') . '/remote.php/dav/files/' . rawurlencode($this->user) . '/' . $encoded;
		$context = stream_context_create(['http' => [
			'method' => $method,
			'header' => implode("\r\n", $headers),
			'content' => $body,
			'ignore_errors' => true,
		]]);
		$answer = file_get_contents($url, false, $context);
		$status = (int)(explode(' ', $http_response_header[0] ?? '')[1] ?? 0);
		return [$status, $answer === false ? '' : $answer];
	}
}
