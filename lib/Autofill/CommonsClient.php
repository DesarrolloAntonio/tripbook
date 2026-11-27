<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Autofill;

use OCA\Tripbook\Http\JsonFetcher;
use OCA\Tripbook\ResponseDefinitions;
use OCA\Tripbook\Sync\Validator\UrlField;

/**
 * Suggests freely licensed photos of a place from Wikimedia Commons, with what is needed to
 * credit their authors. Every failure gives no suggestions.
 *
 * @psalm-import-type TripbookPhotoSuggestion from ResponseDefinitions
 */
class CommonsClient {
	public const string API_URL = 'https://commons.wikimedia.org/w/api.php';
	public const int DEFAULT_LIMIT = 10;
	public const int THUMBNAIL_WIDTH = 400;

	/** Where Commons serves its files; the only host photos are imported from. */
	public const string IMAGE_HOST = 'upload.wikimedia.org';
	/** Where Commons serves scaled copies; only thumbnails (shown by the browser) may come from it. */
	public const string THUMB_HOST = 'thumb.wikimedia.org';
	private const string PAGE_HOST = 'commons.wikimedia.org';

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly JsonFetcher $fetcher,
	) {
	}

	/**
	 * @param string|null $mainImage Commons file name (Wikidata P18), listed first
	 * @param string|null $category Commons category name (Wikidata P373)
	 * @return list<TripbookPhotoSuggestion>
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
	 * @return TripbookPhotoSuggestion|null null when the file is not hosted on Wikimedia or has no known license
	 */
	private static function suggestionFrom(array $page): ?array {
		$info = JsonNode::children($page, 'imageinfo')[0] ?? [];
		$thumbUrl = self::withoutQuery(JsonNode::string($info, 'thumburl'));
		$fullUrl = self::withoutQuery(JsonNode::string($info, 'url'));
		$pageUrl = JsonNode::string($info, 'descriptionurl');
		$license = self::metadataText($info, 'LicenseShortName');
		if (!self::isOnHost($thumbUrl, self::IMAGE_HOST, self::THUMB_HOST) || !self::isOnHost($fullUrl, self::IMAGE_HOST) || !self::isOnHost($pageUrl, self::PAGE_HOST) || $license === '') {
			return null;
		}
		return [
			'thumbUrl' => $thumbUrl,
			'fullUrl' => $fullUrl,
			'pageUrl' => $pageUrl,
			'author' => self::metadataText($info, 'Artist'),
			'license' => $license,
			// Contributor-editable and shown as a link: only a valid web URL may pass.
			'licenseUrl' => UrlField::validOrNull(self::metadataText($info, 'LicenseUrl')) ?? '',
		];
	}

	/**
	 * Commons adds tracking parameters to its file URLs; without them a file has one URL, which
	 * keeps suggestions unique and is what the import accepts.
	 */
	private static function withoutQuery(?string $url): ?string {
		return $url === null ? null : explode('#', explode('?', $url, 2)[0], 2)[0];
	}

	/**
	 * @psalm-assert-if-true string $url
	 */
	private static function isOnHost(?string $url, string ...$hosts): bool {
		return $url !== null && parse_url($url, PHP_URL_SCHEME) === 'https' && in_array(parse_url($url, PHP_URL_HOST), $hosts, true);
	}

	/**
	 * @param array<array-key, mixed> $info the image info of a file; its metadata values may hold HTML
	 */
	private static function metadataText(array $info, string $field): string {
		$value = JsonNode::string($info, 'extmetadata', $field, 'value');
		return $value === null ? '' : trim(html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5));
	}
}
