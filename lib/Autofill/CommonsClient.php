<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Autofill;

use OCA\Tripbook\Http\JsonFetcher;

/**
 * Suggests freely licensed photos of a place from Wikimedia Commons, with what is needed to
 * credit their authors. Every failure gives no suggestions.
 *
 * @psalm-suppress UnusedClass used by the autofill service
 * @psalm-type Suggestion = array{thumbUrl: string, fullUrl: string, pageUrl: string, author: string, license: string, licenseUrl: string}
 */
class CommonsClient {
	public const string API_URL = 'https://commons.wikimedia.org/w/api.php';
	public const int DEFAULT_LIMIT = 10;
	public const int THUMBNAIL_WIDTH = 400;

	private const string IMAGE_HOST = 'upload.wikimedia.org';
	private const string PAGE_HOST = 'commons.wikimedia.org';

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly JsonFetcher $fetcher,
	) {
	}

	/**
	 * @param string|null $mainImage Commons file name (Wikidata P18), listed first
	 * @param string|null $category Commons category name (Wikidata P373)
	 * @return list<Suggestion>
	 */
	public function suggest(?string $mainImage, ?string $category, int $limit = self::DEFAULT_LIMIT): array {
		$pages = [];
		if ($mainImage !== null) {
			$pages = [...$pages, ...$this->queryPages(['titles' => 'File:' . $mainImage])];
		}
		if ($category !== null) {
			$pages = [...$pages, ...$this->queryPages([
				'generator' => 'categorymembers',
				'gcmtype' => 'file',
				'gcmtitle' => 'Category:' . $category,
				'gcmlimit' => $limit,
			])];
		}

		$suggestions = [];
		foreach ($pages as $page) {
			$suggestion = self::suggestionFrom($page);
			if ($suggestion !== null) {
				$suggestions[$suggestion['fullUrl']] ??= $suggestion;
			}
		}
		return array_slice(array_values($suggestions), 0, $limit);
	}

	/**
	 * @param array<string, string|int> $selection which files to describe
	 * @return list<array<array-key, mixed>> the file pages with their image info
	 */
	private function queryPages(array $selection): array {
		$body = $this->fetcher->getFromPublicService(self::API_URL . '?' . http_build_query([
			'action' => 'query',
			'prop' => 'imageinfo',
			'iiprop' => 'url|extmetadata',
			'iiurlwidth' => self::THUMBNAIL_WIDTH,
			'format' => 'json',
			...$selection,
		]));
		return JsonNode::children($body ?? [], 'query', 'pages');
	}

	/**
	 * @param array<array-key, mixed> $page
	 * @return Suggestion|null null when the file is not hosted on Wikimedia or has no known license
	 */
	private static function suggestionFrom(array $page): ?array {
		$info = JsonNode::children($page, 'imageinfo')[0] ?? [];
		$thumbUrl = JsonNode::string($info, 'thumburl');
		$fullUrl = JsonNode::string($info, 'url');
		$pageUrl = JsonNode::string($info, 'descriptionurl');
		$license = self::metadataText($info, 'LicenseShortName');
		if (!self::isOnHost($thumbUrl, self::IMAGE_HOST) || !self::isOnHost($fullUrl, self::IMAGE_HOST) || !self::isOnHost($pageUrl, self::PAGE_HOST) || $license === '') {
			return null;
		}
		return [
			'thumbUrl' => $thumbUrl,
			'fullUrl' => $fullUrl,
			'pageUrl' => $pageUrl,
			'author' => self::metadataText($info, 'Artist'),
			'license' => $license,
			'licenseUrl' => self::webUrlOrEmpty(self::metadataText($info, 'LicenseUrl')),
		];
	}

	/** The license URL is contributor-editable and ends up in a link: only web URLs may pass. */
	private static function webUrlOrEmpty(string $url): string {
		return in_array(parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true) ? $url : '';
	}

	/**
	 * @psalm-assert-if-true string $url
	 */
	private static function isOnHost(?string $url, string $host): bool {
		return $url !== null && parse_url($url, PHP_URL_SCHEME) === 'https' && parse_url($url, PHP_URL_HOST) === $host;
	}

	/**
	 * @param array<array-key, mixed> $info the image info of a file; its metadata values may hold HTML
	 */
	private static function metadataText(array $info, string $field): string {
		$value = JsonNode::string($info, 'extmetadata', $field, 'value');
		return $value === null ? '' : trim(html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5));
	}
}
