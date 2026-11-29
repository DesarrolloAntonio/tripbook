<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Reference;

use OCA\Tripbook\AppInfo\Application;
use OCA\Tripbook\Sync\Uuid;
use OCP\IURLGenerator;

/**
 * Tells the links to a place of this Nextcloud instance from any other text.
 */
final class PlaceUrls {
	/** The app's pages, with and without the front controller in the path (both reach the app). */
	private const array APP_PATHS = ['/apps/' . Application::APP_ID, '/index.php/apps/' . Application::APP_ID];
	/** `/place/{id}` shows a place in the list, `/map/place/{id}` on the map. */
	private const string PLACE_PATH = '/(?:map/)?place/';
	/** Looks like an id: the capture is checked as a UUID afterwards. */
	private const string ID_PATTERN = '([0-9a-f-]{36})';
	/** What a link may carry after the id without pointing elsewhere: a trailing slash, a query, a fragment. */
	private const string URL_SUFFIX = '/?(?:[?#].*)?';

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly IURLGenerator $urls,
	) {
	}

	/** The id of the place a link of this instance points to; null for any other text. */
	public function placeId(string $text): ?string {
		// getAbsoluteURL() uses the host of the current request: a link with another trusted domain
		// of the same instance is not recognized (the same limitation as the Deck provider).
		$bases = array_map(fn (string $path): string => preg_quote($this->urls->getAbsoluteURL($path), '~'), self::APP_PATHS);
		$pattern = '~^(?:' . implode('|', $bases) . ')' . self::PLACE_PATH . self::ID_PATTERN . self::URL_SUFFIX . '$~i';
		if (preg_match($pattern, trim($text), $matches) !== 1) {
			return null;
		}
		$id = strtolower($matches[1]);
		return Uuid::isV7($id) ? $id : null;
	}
}
