<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Sync\Validator;

use OCA\Tripbook\Db\Collection;
use OCA\Tripbook\Db\Membership;
use OCA\Tripbook\Db\Photo;
use OCA\Tripbook\Db\Place;
use OCA\Tripbook\Exception\ValidationFailed;
use OCA\Tripbook\Sync\Uuid;

/**
 * Pure (no DB) validation of place fields.
 */
final class PlaceValidator implements EntityValidator {
	public const array CATEGORIES = ['general', 'place', 'hotel', 'tour', 'route'];
	public const array STATUSES = ['planned', 'visited'];
	public const int MIN_RATING = 1;
	public const int MAX_RATING = 5;
	public const int MAX_TAGS = 50;
	public const int MAX_TAG_LENGTH = 64;
	public const int MAX_URL_LENGTH = 2048;
	public const int MAX_DESCRIPTION_LENGTH = 100_000;
	/** Decimals kept of a coordinate (about 1 cm). */
	public const int COORDINATE_DECIMALS = 7;

	#[\Override]
	public function validate(array $fields, Place|Collection|Membership|Photo|null $current): array {
		if ($current !== null && !$current instanceof Place) {
			throw new \InvalidArgumentException('PlaceValidator only validates places');
		}

		$errors = [];
		$normalized = [];
		/** @psalm-suppress MixedAssignment */
		foreach ($fields as $field => $value) {
			try {
				$normalized[$field] = match ($field) {
					'name' => $this->name($value),
					'description' => $this->optionalString($value, self::MAX_DESCRIPTION_LENGTH),
					'locationText' => $this->optionalString($value, 255),
					'latitude' => $this->coordinate($value, 90.0),
					'longitude' => $this->coordinate($value, 180.0),
					'category' => $this->oneOf($value, self::CATEGORIES),
					'status' => $this->oneOf($value, self::STATUSES),
					'rating' => $this->rating($value),
					'link', 'sourceUrl' => $this->url($value),
					'tags' => $this->tags($value),
					// Pure check only; PlaceGuard checks that the photo is a live photo of this place.
					'coverPhotoId' => $value === null || (is_string($value) && Uuid::isV7($value)) ? $value : throw new \DomainException('must be null or a photo id'),
					default => throw new \DomainException('unknown field'),
				};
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

	#[\Override]
	public function defaults(): array {
		return ['category' => 'general', 'status' => 'planned', 'tags' => []];
	}

	#[\Override]
	public function coupledFields(): array {
		return [['latitude', 'longitude']];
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

	/**
	 * An absolute http(s) URL with a host, stored as sent. Unlike FILTER_VALIDATE_URL (ASCII
	 * only), UTF-8 is accepted in the path, query and fragment and in the host (IDN), since
	 * that is what users copy from a browser's address bar.
	 */
	private function url(mixed $value): ?string {
		if ($value === null) {
			return null;
		}
		$error = 'must be null or an http(s) URL of at most ' . self::MAX_URL_LENGTH . ' bytes';
		if (!is_string($value) || strlen($value) > self::MAX_URL_LENGTH || !mb_check_encoding($value, 'UTF-8')
			// No whitespace or control characters anywhere (ASCII or Unicode), and no backslash:
			// browsers read it as "/", parse_url() does not, so the two would see different hosts.
			|| preg_match('/[\s\p{Z}\p{Cc}\\\\]/u', $value) === 1) {
			throw new \DomainException($error);
		}
		$parts = parse_url($value);
		$scheme = $parts === false ? '' : strtolower($parts['scheme'] ?? '');
		$host = $parts === false ? '' : ($parts['host'] ?? '');
		if (!in_array($scheme, ['http', 'https'], true)
			|| !str_starts_with(strtolower($value), $scheme . '://')
			|| preg_match('/^(?:\[[0-9A-Fa-f:.]+\]|[^\/?#@\[\]<>"]+)$/u', $host) !== 1) {
			throw new \DomainException($error);
		}
		return $value;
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
			if (!is_string($tag) || !mb_check_encoding($tag, 'UTF-8')) {
				throw new \DomainException('must be a list of strings');
			}
			$tag = trim($tag);
			$length = mb_strlen($tag);
			if ($length < 1 || $length > self::MAX_TAG_LENGTH) {
				throw new \DomainException('each tag must be 1-' . self::MAX_TAG_LENGTH . ' characters');
			}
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
