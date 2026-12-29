<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Db;

use OCA\Tripbook\Sync\Uuid;
use OCA\Tripbook\Sync\Validator\PlaceValidator;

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
	public const int MAX_FILTER_TAGS = 20;

	/**
	 * @param list<string> $tags Exact match for every tag, case-insensitive (AND).
	 */
	public function __construct(
		public ?string $category = null,
		public ?string $status = null,
		/** Only places with a live membership in this collection. */
		public ?string $collectionId = null,
		/** Exact match, case-insensitive. */
		public ?string $tag = null,
		/** Substring of name, location text or description, whatever its case and accents. */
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
		public array $tags = [],
	) {
	}

	/**
	 * Normalized (lowercased, deduplicated) list of every tag a place must carry (AND).
	 *
	 * @return list<string>
	 */
	public function requiredTags(): array {
		$all = [];
		if ($this->tag !== null && trim($this->tag) !== '') {
			$lower = mb_strtolower(trim($this->tag));
			$all[$lower] = $lower;
		}
		foreach ($this->tags as $tag) {
			$trimmed = trim($tag);
			if ($trimmed !== '') {
				$lower = mb_strtolower($trimmed);
				$all[$lower] = $lower;
			}
		}
		return array_values($all);
	}

	/** @return array<string, string> the invalid criteria, by query parameter name */
	public function errors(): array {
		$errors = [];
		if ($this->category !== null && !in_array($this->category, PlaceValidator::CATEGORIES, true) && !Uuid::isV7($this->category)) {
			$errors['category'] = 'must be one of: ' . implode(', ', PlaceValidator::CATEGORIES) . ', or a category id';
		}
		if ($this->status !== null && !in_array($this->status, PlaceValidator::STATUSES, true)) {
			$errors['status'] = 'must be one of: ' . implode(', ', PlaceValidator::STATUSES);
		}
		if ($this->collectionId !== null && !Uuid::isV7($this->collectionId)) {
			$errors['collection'] = 'must be a lowercase UUID v7';
		}
		if ($this->minRating !== null && ($this->minRating < PlaceValidator::MIN_RATING || $this->minRating > PlaceValidator::MAX_RATING)) {
			$errors['minRating'] = 'must be ' . PlaceValidator::MIN_RATING . ' to ' . PlaceValidator::MAX_RATING;
		}
		if ($this->maxDriveSeconds !== null && $this->maxDriveSeconds < 0) {
			$errors['maxDriveSeconds'] = 'must not be negative';
		}
		if (!in_array($this->sort, self::SORTS, true)) {
			$errors['sort'] = 'must be one of: ' . implode(', ', self::SORTS);
		}
		if (!in_array($this->order, self::ORDERS, true)) {
			$errors['order'] = 'must be one of: ' . implode(', ', self::ORDERS);
		}
		if (count($this->tags) > self::MAX_FILTER_TAGS) {
			$errors['tags'] = 'cannot filter by more than ' . self::MAX_FILTER_TAGS . ' tags';
		}
		return $errors;
	}

	/** The order used when the client names none: newest and best first, nearest first. */
	public static function defaultOrder(string $sort): string {
		return $sort === self::SORT_UPDATED || $sort === self::SORT_RATING ? self::DESC : self::ASC;
	}
}
