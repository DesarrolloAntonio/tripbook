<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

use OCA\Tripbook\AppInfo\Application;
use OCA\Tripbook\Sync\Uuid;
use OCP\IURLGenerator;

/**
 * The absolute URLs of the app that Nextcloud surfaces outside it (unified search, dashboard, link
 * previews), and the way back: which place a pasted link points to.
 */
final class PlaceLinks {
	private const string APP_ROUTE = 'tripbook.page.index';
	/** The route of /place/{id}: the framework appends the `place` postfix to the app route. */
	private const string PLACE_ROUTE = self::APP_ROUTE . 'place';
	/** The route of /trips: the framework appends the `trips` postfix to the app route. */
	private const string TRIPS_ROUTE = self::APP_ROUTE . 'trips';
	/** The route of /trip/{tripId}: the framework appends the `trip` postfix to the app route. */
	private const string TRIP_ROUTE = self::APP_ROUTE . 'trip';
	private const string TRIP_PHOTO_PREVIEW_ROUTE = 'ocs.tripbook.tripphoto.preview';
	/** The front end router shows the form to create a place at /place/new, which the server route /place/{id} serves. */
	private const string NEW_PLACE_ID = 'new';

	/** The app's pages, with and without the front controller in the path (both reach the app). */
	private const array APP_PATHS = ['/apps/' . Application::APP_ID, '/index.php/apps/' . Application::APP_ID];
	/**
	 * What follows the app path in a link to a place: `/place/{id}` is the route PLACE_ROUTE, which
	 * the front end router also serves as `/map/place/{id}` (the place on the map).
	 */
	private const string PLACE_PATH = '/(?:map/)?place/';
	private const string TRIP_PATH = '/trip/';
	/** Looks like an id: the capture is checked as a UUID afterwards. */
	private const string ID_PATTERN = '([0-9a-f-]{36})';
	/** What a link may carry after the id without pointing elsewhere: a trailing slash, a query, a fragment. */
	private const string URL_SUFFIX = '/?(?:[?#].*)?';

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly IURLGenerator $urls,
	) {
	}

	public function app(): string {
		return $this->urls->linkToRouteAbsolute(self::APP_ROUTE);
	}

	public function place(string $placeId): string {
		return $this->urls->linkToRouteAbsolute(self::PLACE_ROUTE, ['id' => $placeId]);
	}

	public function trips(): string {
		return $this->urls->linkToRouteAbsolute(self::TRIPS_ROUTE);
	}

	public function trip(string $tripId): string {
		return $this->urls->linkToRouteAbsolute(self::TRIP_ROUTE, ['tripId' => $tripId]);
	}

	public function tripPhotoPreview(string $photoId, int $size = 256, bool $crop = false): string {
		$params = ['id' => $photoId, 'x' => $size, 'y' => $size];
		if ($crop) {
			$params['crop'] = 1;
		}
		return $this->urls->linkToRouteAbsolute(self::TRIP_PHOTO_PREVIEW_ROUTE, $params);
	}

	public function newPlace(): string {
		return $this->place(self::NEW_PLACE_ID);
	}

	/** The dark glyph: Nextcloud inverts it itself where the background is dark. */
	public function appIcon(): string {
		return $this->urls->getAbsoluteURL($this->urls->imagePath(Application::APP_ID, Application::DARK_ICON));
	}

	/** The id of the place a link of this instance points to; null for any other text. */
	public function placeIdIn(string $text): ?string {
		return $this->entityIdIn($text, self::PLACE_PATH);
	}

	/** The id of the trip a link of this instance points to; null for any other text. */
	public function tripIdIn(string $text): ?string {
		return $this->entityIdIn($text, self::TRIP_PATH);
	}

	private function entityIdIn(string $text, string $entityPath): ?string {
		// getAbsoluteURL() uses the host of the current request: a link with another trusted domain
		// of the same instance is not recognized (the same limitation as the Deck provider).
		$bases = array_map(fn (string $path): string => preg_quote($this->urls->getAbsoluteURL($path), '~'), self::APP_PATHS);
		$pattern = '~^(?:' . implode('|', $bases) . ')' . $entityPath . self::ID_PATTERN . self::URL_SUFFIX . '$~i';
		if (preg_match($pattern, trim($text), $matches) !== 1) {
			return null;
		}
		$id = strtolower($matches[1]);
		return Uuid::isV7($id) ? $id : null;
	}
}
