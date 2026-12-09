<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

const COMMONS_API_URL = 'https://commons.wikimedia.org/w/api.php';

/** The host the photo import fetches from (CommonsClient::IMAGE_HOST). */
const COMMONS_IMAGE_HOST = 'upload.wikimedia.org';

/** Wide enough for the sidebar, small enough for a quick import. */
const COMMONS_PHOTO_WIDTH = 1280;

/** Wikimedia asks automated clients to name themselves with a contact URL. */
const COMMONS_USER_AGENT = 'Tripbook-demo-seed/1.0 (+https://github.com/DesarrolloAntonio/tripbook)';

/**
 * What the photo import endpoint needs to fetch and credit a Commons file: a scaled copy on
 * upload.wikimedia.org, its page, author and license.
 *
 * @return array{fullUrl: string, pageUrl: string, author: string, license: string}
 * @throws RuntimeException when Commons does not answer or does not know the file
 */
function commonsPhoto(string $fileName): array {
	$url = COMMONS_API_URL . '?' . http_build_query([
		'action' => 'query',
		'format' => 'json',
		'prop' => 'imageinfo',
		'iiprop' => 'url|extmetadata',
		'iiurlwidth' => COMMONS_PHOTO_WIDTH,
		'titles' => 'File:' . $fileName,
	]);
	$context = stream_context_create(['http' => ['header' => 'User-Agent: ' . COMMONS_USER_AGENT, 'ignore_errors' => true]]);
	$answer = @file_get_contents($url, false, $context);
	$pages = $answer === false ? [] : (json_decode($answer, true)['query']['pages'] ?? []);
	$info = array_values($pages)[0]['imageinfo'][0] ?? null;
	if ($info === null) {
		throw new RuntimeException("Commons did not describe $fileName");
	}
	return [
		'fullUrl' => onImageHost($info['thumburl']),
		'pageUrl' => $info['descriptionurl'],
		'author' => metadataText($info, 'Artist'),
		'license' => metadataText($info, 'LicenseShortName'),
	];
}

/**
 * The same scaled copy on the image host, without tracking parameters: the import takes full
 * files from upload.wikimedia.org only (the rule of CommonsClient::suggestionFrom()), and the
 * originals are too large for a demo, so the script asks for the scaled copy, which Commons
 * names on thumb.wikimedia.org but also serves under the same path on upload.wikimedia.org.
 */
function onImageHost(string $thumbUrl): string {
	return 'https://' . COMMONS_IMAGE_HOST . parse_url($thumbUrl, PHP_URL_PATH);
}

/** A metadata value of Commons as plain text: they may hold HTML. */
function metadataText(array $info, string $field): string {
	return trim(html_entity_decode(strip_tags($info['extmetadata'][$field]['value'] ?? ''), ENT_QUOTES | ENT_HTML5));
}
