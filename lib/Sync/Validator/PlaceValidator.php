<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Sync\Validator;

use OCA\Tripbook\Db\Category;
use OCA\Tripbook\Db\Photo;
use OCA\Tripbook\Db\Place;
use OCA\Tripbook\Db\SyncEntity;
use OCA\Tripbook\Exception\ValidationFailed;
use OCA\Tripbook\Sync\Uuid;

/**
 * Pure (no DB) validation of place fields.
 */
final class PlaceValidator implements EntityValidator {
	public const string CATEGORY_GENERAL = 'general';
	public const string CATEGORY_PLACE = 'place';
	public const string CATEGORY_HOTEL = 'hotel';
	public const string CATEGORY_TOUR = 'tour';
	public const string CATEGORY_ROUTE = 'route';
	public const array CATEGORIES = [self::CATEGORY_GENERAL, self::CATEGORY_PLACE, self::CATEGORY_HOTEL, self::CATEGORY_TOUR, self::CATEGORY_ROUTE];
	public const string STATUS_PLANNED = 'planned';
	public const string STATUS_VISITED = 'visited';
	public const array STATUSES = [self::STATUS_PLANNED, self::STATUS_VISITED];
	public const int MIN_RATING = 1;
	public const int MAX_RATING = 5;
	public const int MAX_TAGS = 50;
	public const int MAX_TAG_LENGTH = 64;
	public const int MAX_DESCRIPTION_LENGTH = 100_000;
	public const int MAX_LOCATION_TEXT_LENGTH = 255;
	public const float MAX_LATITUDE = 90.0;
	public const float MAX_LONGITUDE = 180.0;
	/** Decimals kept of a coordinate (about 1 cm). */
	public const int COORDINATE_DECIMALS = 7;

	#[\Override]
	public function validate(array $fields, ?SyncEntity $current): array {
		if ($current !== null && !$current instanceof Place) {
			throw new \InvalidArgumentException('PlaceValidator only validates places');
		}

		$errors = [];
		$normalized = [];
		/** @psalm-suppress MixedAssignment */
		foreach ($fields as $field => $value) {
			try {
				$normalized[$field] = $this->normalize($field, $value);
			} catch (\DomainException $e) {
				$errors[$field] = $e->getMessage();
			}
		}

		if ($current === null && !array_key_exists('name', $fields)) {
			$errors['name'] = 'required';
		}

		if (!isset($errors['latitude']) && !isset($errors['longitude'])) {
			$latitude = array_key_exists('latitude', $normalized) ? $normalized['latitude'] : $current?->latitude;
			$longitude = array_key_exists('longitude', $normalized) ? $normalized['longitude'] : $current?->longitude;
			if (($latitude === null) !== ($longitude === null)) {
				$errors['latitude'] = $errors['longitude'] = 'latitude and longitude must be both set or both null';
			}
		}

		if ($errors !== []) {
			throw new ValidationFailed($errors);
		}
		return $normalized;
	}

	/**
	 * The fields that are valid on their own, normalized; invalid and unknown ones are left out.
	 * Unlike validate(), nothing is required and coupled fields are not checked: for drafts
	 * built from sources we do not control (autofill), which keep whatever is usable.
	 *
	 * @param array<string, mixed> $fields
	 * @return array<string, mixed>
	 */
	public function validFields(array $fields): array {
		$valid = [];
		/** @psalm-suppress MixedAssignment */
		foreach ($fields as $field => $value) {
			try {
				$normalized = $this->normalize($field, $value);
				// Whose category an id is needs the database (PlaceGuard): drafts keep built-in ones only.
				if ($field !== 'category' || in_array($normalized, self::CATEGORIES, true)) {
					$valid[$field] = $normalized;
				}
			} catch (\DomainException) {
				// Left out of the draft: that is the purpose of this method.
			}
		}
		return $valid;
	}

	#[\Override]
	public function defaults(): array {
		return ['category' => self::CATEGORY_GENERAL, 'status' => self::STATUS_PLANNED, 'tags' => []];
	}

	#[\Override]
	public function coupledFields(): array {
		return [['latitude', 'longitude']];
	}

	/**
	 * @return string|float|int|list<string>|null
	 * @throws \DomainException when the value is not valid for the field, or the field is unknown
	 */
	private function normalize(string $field, mixed $value): string|float|int|array|null {
		return match ($field) {
			'name' => $this->name($value),
			'description' => $this->optionalString($value, self::MAX_DESCRIPTION_LENGTH),
			'locationText' => $this->optionalString($value, self::MAX_LOCATION_TEXT_LENGTH),
			'latitude' => $this->coordinate($value, self::MAX_LATITUDE),
			'longitude' => $this->coordinate($value, self::MAX_LONGITUDE),
			'category' => $this->category($value),
			'status' => $this->oneOf($value, self::STATUSES),
			'rating' => $this->rating($value),
			'link', 'sourceUrl' => UrlField::validate($value),
			'tags' => $this->tags($value),
			// Pure check only; PlaceGuard checks that the photo is a live photo of this place.
			'coverPhotoId' => $value === null || (is_string($value) && Uuid::isV7($value)) ? $value : throw new \DomainException('must be null or a photo id'),
			default => throw new \DomainException('unknown field'),
		};
	}

	private function string(mixed $value): string {
		if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
			throw new \DomainException('must be a UTF-8 string');
		}
		return $value;
	}

	private function name(mixed $value): string {
		$name = trim($this->string($value));
		$length = mb_strlen($name);
		if ($length < 1 || $length > 255) {
			throw new \DomainException('must be 1-255 characters');
		}
		return $name;
	}

	private function optionalString(mixed $value, ?int $maxLength): ?string {
		if ($value === null) {
			return null;
		}
		$string = $this->string($value);
		if ($maxLength !== null && mb_strlen($string) > $maxLength) {
			throw new \DomainException('must be at most ' . $maxLength . ' characters');
		}
		return $string;
	}

	private function coordinate(mixed $value, float $limit): ?float {
		if ($value === null) {
			return null;
		}
		if ((!is_int($value) && !is_float($value)) || !is_finite((float)$value) || abs((float)$value) > $limit) {
			throw new \DomainException('must be a number between -' . $limit . ' and ' . $limit);
		}
		// Rounded, so that a value sent again compares equal to the stored one (no float churn).
		return round((float)$value, self::COORDINATE_DECIMALS);
	}

	/** A built-in category, or the id of a custom one (PlaceGuard checks that it is a live category of the user). */
	private function category(mixed $value): string {
		if (!is_string($value) || (!in_array($value, self::CATEGORIES, true) && !Uuid::isV7($value))) {
			throw new \DomainException('must be one of: ' . implode(', ', self::CATEGORIES) . ', or the id of one of your categories');
		}
		return $value;
	}

	/** @param list<string> $allowed */
	private function oneOf(mixed $value, array $allowed): string {
		if (!is_string($value) || !in_array($value, $allowed, true)) {
			throw new \DomainException('must be one of: ' . implode(', ', $allowed));
		}
		return $value;
	}

	private function rating(mixed $value): ?int {
		if ($value === null) {
			return null;
		}
		if (!is_int($value) || $value < self::MIN_RATING || $value > self::MAX_RATING) {
			throw new \DomainException('must be null or an integer 1-5');
		}
		return $value;
	}

	/** @return ?string the tag as it is stored (trimmed); null when it is not a text of 1 to 64 characters */
	public static function tag(mixed $tag): ?string {
		if (!is_string($tag) || !mb_check_encoding($tag, 'UTF-8')) {
			return null;
		}
		$tag = trim($tag);
		$length = mb_strlen($tag);
		return $length < 1 || $length > self::MAX_TAG_LENGTH ? null : $tag;
	}

	/** @return list<string> */
	private function tags(mixed $value): array {
		if (!is_array($value) || !array_is_list($value)) {
			throw new \DomainException('must be a list of strings');
		}
		if (count($value) > self::MAX_TAGS) {
			throw new \DomainException('at most ' . self::MAX_TAGS . ' tags');
		}
		$tags = [];
		$seen = [];
		/** @psalm-suppress MixedAssignment */
		foreach ($value as $tag) {
			$tag = self::tag($tag) ?? throw new \DomainException(is_string($tag) && mb_check_encoding($tag, 'UTF-8')
				? 'each tag must be 1-' . self::MAX_TAG_LENGTH . ' characters'
				: 'must be a list of strings');
			$key = mb_strtolower($tag);
			if (isset($seen[$key])) {
				throw new \DomainException('duplicate tag: ' . $tag);
			}
			$seen[$key] = true;
			$tags[] = $tag;
		}
		return $tags;
	}
}
