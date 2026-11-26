<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Db;

/**
 * Criteria of PlaceRepository::search(); null means "do not filter".
 */
final readonly class PlaceFilter {
	public const string SORT_NAME = 'name';
	public const string SORT_UPDATED = 'updated';
	public const string SORT_RATING = 'rating';
	public const string SORT_TRAVEL = 'travel';
	public const array SORTS = [self::SORT_NAME, self::SORT_UPDATED, self::SORT_RATING, self::SORT_TRAVEL];
	public const string ASC = 'asc';
	public const string DESC = 'desc';
	public const array ORDERS = [self::ASC, self::DESC];

	public function __construct(
		public ?string $category = null,
		public ?string $status = null,
		/** Only places with a live membership in this collection. */
		public ?string $collectionId = null,
		/** Exact match, case-insensitive. */
		public ?string $tag = null,
		/** Case-insensitive substring of name, location text or description. */
		public ?string $search = null,
		public ?int $minRating = null,
		/** Only places whose known drive time is at most this; places without one never match. */
		public ?int $maxDriveSeconds = null,
		/** One of SORTS. Places without a rating or drive time come last in either order. */
		public string $sort = self::SORT_NAME,
		/** One of ORDERS. */
		public string $order = self::ASC,
		public int $limit = 200,
		public int $offset = 0,
	) {
	}

	/** The order used when the client names none: newest and best first, nearest first. */
	public static function defaultOrder(string $sort): string {
		return $sort === self::SORT_UPDATED || $sort === self::SORT_RATING ? self::DESC : self::ASC;
	}
}
