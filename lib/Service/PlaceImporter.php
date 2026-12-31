<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

use OCA\Tripbook\Db\CategoryRepository;
use OCA\Tripbook\Db\CollectionRepository;
use OCA\Tripbook\Db\Place;
use OCA\Tripbook\Db\PlaceRepository;
use OCA\Tripbook\Exception\ValidationFailed;
use OCA\Tripbook\ResponseDefinitions;
use OCA\Tripbook\Sync\ApplyResult;
use OCA\Tripbook\Sync\EntityType;
use OCA\Tripbook\Sync\EntityWriter;
use OCA\Tripbook\Sync\Mutation;
use OCA\Tripbook\Sync\Uuid;
use OCA\Tripbook\Sync\Validator\PlaceValidator;
use OCA\Tripbook\Sync\Validator\UrlField;
use Psr\Log\LoggerInterface;

/**
 * Previews and imports places from GeoJSON / Google Maps Takeout / KML / GPX / CSV files,
 * detecting duplicates against the user's existing live places and writing every imported place
 * (and optional collection membership) through EntityWriter so sync versions and travel times
 * stay consistent.
 *
 * @psalm-import-type TripbookPlaceImportPreview from ResponseDefinitions
 * @psalm-import-type TripbookPlaceImportResult from ResponseDefinitions
 * @psalm-import-type ParsedPlace from PlaceImportParser
 */
final class PlaceImporter {
	/** Same-name places within this distance are flagged as duplicates. */
	private const float SAME_NAME_RADIUS_M = 150.0;
	/** Different-name places within this distance are flagged as duplicates (likely same pin). */
	private const float SAME_SPOT_RADIUS_M = 25.0;

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly PlaceRepository $places,
		private readonly CategoryRepository $categories,
		private readonly CollectionRepository $collections,
		private readonly EntityWriter $writer,
		private readonly LoggerInterface $logger,
	) {
	}

	/**
	 * Parses `$content` (UTF-8 text or base64-encoded ZIP/KMZ archive) and marks probable
	 * duplicates against the user's existing places and earlier entries in the same file.
	 *
	 * @return TripbookPlaceImportPreview
	 * @throws ValidationFailed
	 */
	public function preview(string $userId, string $content, ?string $fileName = null, string $encoding = 'utf8'): array {
		if ($encoding === 'base64') {
			$decoded = base64_decode($content, true);
			if (!is_string($decoded)) {
				throw new ValidationFailed(['content' => 'Invalid base64 archive payload']);
			}
			$parsed = PlaceImportParser::parseArchive($decoded, $fileName);
		} elseif ($encoding === 'utf8') {
			$parsed = PlaceImportParser::parse($content, $fileName);
		} else {
			throw new ValidationFailed(['encoding' => 'must be utf8 or base64']);
		}
		$existing = $this->places->findAllLive($userId);

		$known = array_map(static fn (Place $place): array => [
			'name' => $place->name,
			'normName' => self::normName($place->name),
			'lat' => $place->latitude,
			'lon' => $place->longitude,
			'link' => $place->link,
		], $existing);

		$previewPlaces = [];
		$duplicateCount = 0;
		foreach ($parsed['places'] as $item) {
			$duplicateOf = self::findDuplicate($item, $known);
			$isDuplicate = $duplicateOf !== null;
			if ($isDuplicate) {
				$duplicateCount++;
			} else {
				$known[] = [
					'name' => $item['name'],
					'normName' => self::normName($item['name']),
					'lat' => $item['latitude'],
					'lon' => $item['longitude'],
					'link' => $item['link'],
				];
			}
			$previewPlaces[] = [
				...$item,
				'duplicate' => $isDuplicate,
				'duplicateOf' => $duplicateOf,
			];
		}

		return [
			'format' => $parsed['format'],
			'places' => $previewPlaces,
			'total' => count($previewPlaces),
			'duplicateCount' => $duplicateCount,
			'skippedInvalid' => $parsed['skippedInvalid'],
			'skippedFiles' => $parsed['skippedFiles'],
		];
	}

	/**
	 * Creates the selected places via EntityWriter (and optionally links them to a collection).
	 *
	 * @param list<array<string, mixed>> $places
	 * @param list<string> $extraTags
	 * @return TripbookPlaceImportResult
	 * @throws ValidationFailed
	 */
	public function import(
		string $userId,
		array $places,
		string $defaultStatus = PlaceValidator::STATUS_PLANNED,
		string $defaultCategory = PlaceValidator::CATEGORY_GENERAL,
		?string $collectionId = null,
		array $extraTags = [],
	): array {
		$errors = [];
		if ($places === []) {
			$errors['places'] = 'must contain at least one place';
		} elseif (count($places) > PlaceImportParser::MAX_PLACES) {
			$errors['places'] = 'at most ' . PlaceImportParser::MAX_PLACES . ' places per import';
		}
		if (!in_array($defaultStatus, PlaceValidator::STATUSES, true)) {
			$errors['status'] = 'must be planned or visited';
		}
		if (!in_array($defaultCategory, PlaceValidator::CATEGORIES, true)) {
			$cat = Uuid::isV7($defaultCategory) ? $this->categories->findOwned($userId, $defaultCategory) : null;
			if ($cat === null || $cat->deleted) {
				$errors['category'] = 'unknown category';
			}
		}
		if ($collectionId !== null) {
			$col = Uuid::isV7($collectionId) ? $this->collections->findOwned($userId, $collectionId) : null;
			if ($col === null || $col->deleted) {
				$errors['collectionId'] = 'unknown collection';
			}
		}
		$cleanExtraTags = self::sanitizeTags($extraTags);
		if ($errors !== []) {
			throw new ValidationFailed($errors);
		}

		$created = 0;
		$skipped = 0;
		$collectionFailed = 0;
		$placeIds = [];
		foreach ($places as $raw) {
			$fields = $this->buildFields($raw, $defaultStatus, $defaultCategory, $cleanExtraTags);
			if ($fields === null) {
				$skipped++;
				continue;
			}
			$placeId = Uuid::v7();
			$result = $this->writer->apply($userId, new Mutation(EntityType::Place->value, $placeId, Mutation::UPSERT, null, $fields));
			if ($result->status !== ApplyResult::APPLIED) {
				$skipped++;
				continue;
			}
			$created++;
			$placeIds[] = $placeId;
			if ($collectionId !== null) {
				$membership = $this->writer->apply($userId, new Mutation(EntityType::Membership->value, Uuid::v7(), Mutation::UPSERT, null, [
					'placeId' => $placeId,
					'collectionId' => $collectionId,
				]));
				if ($membership->status !== ApplyResult::APPLIED) {
					$collectionFailed++;
					$this->logger->warning('Imported place {placeId} of {userId} could not be added to collection {collectionId}: {status}', [
						'app' => 'tripbook',
						'placeId' => $placeId,
						'userId' => $userId,
						'collectionId' => $collectionId,
						'status' => $membership->status,
					]);
				}
			}
		}

		return [
			'created' => $created,
			'skipped' => $skipped,
			'collectionFailed' => $collectionFailed,
			'placeIds' => $placeIds,
		];
	}

	/**
	 * @param array<string, mixed> $raw
	 * @param list<string> $extraTags
	 * @return ?array<string, mixed>
	 */
	private function buildFields(array $raw, string $defaultStatus, string $defaultCategory, array $extraTags): ?array {
		$rawName = $raw['name'] ?? null;
		if (!is_string($rawName) || !mb_check_encoding($rawName, 'UTF-8')) {
			return null;
		}
		$name = trim($rawName);
		if ($name === '') {
			return null;
		}
		if (mb_strlen($name) > 255) {
			$name = mb_substr($name, 0, 255);
		}

		$fields = [
			'name' => $name,
			'status' => is_string($raw['status'] ?? null) && in_array($raw['status'], PlaceValidator::STATUSES, true)
				? $raw['status']
				: $defaultStatus,
			'category' => is_string($raw['category'] ?? null) && in_array($raw['category'], PlaceValidator::CATEGORIES, true)
				? $raw['category']
				: $defaultCategory,
		];

		/** @var mixed $rawDescription */
		$rawDescription = $raw['description'] ?? null;
		if (is_string($rawDescription) && trim($rawDescription) !== '') {
			$fields['description'] = mb_substr(trim($rawDescription), 0, PlaceValidator::MAX_DESCRIPTION_LENGTH);
		}
		/** @var mixed $rawLocation */
		$rawLocation = $raw['locationText'] ?? null;
		if (is_string($rawLocation) && trim($rawLocation) !== '') {
			$fields['locationText'] = mb_substr(trim($rawLocation), 0, PlaceValidator::MAX_LOCATION_TEXT_LENGTH);
		}
		/** @var mixed $lat */
		$lat = $raw['latitude'] ?? null;
		/** @var mixed $lon */
		$lon = $raw['longitude'] ?? null;
		if ((is_int($lat) || is_float($lat)) && (is_int($lon) || is_float($lon))) {
			$latF = (float)$lat;
			$lonF = (float)$lon;
			if (is_finite($latF) && is_finite($lonF) && abs($latF) <= PlaceValidator::MAX_LATITUDE && abs($lonF) <= PlaceValidator::MAX_LONGITUDE) {
				$fields['latitude'] = round($latF, PlaceValidator::COORDINATE_DECIMALS);
				$fields['longitude'] = round($lonF, PlaceValidator::COORDINATE_DECIMALS);
			}
		}
		/** @var mixed $rawRating */
		$rawRating = $raw['rating'] ?? null;
		if (is_int($rawRating) && $rawRating >= PlaceValidator::MIN_RATING && $rawRating <= PlaceValidator::MAX_RATING) {
			$fields['rating'] = $rawRating;
		}
		$link = UrlField::validOrNull($raw['link'] ?? null);
		if ($link !== null) {
			$fields['link'] = $link;
		}
		/** @var mixed $rawTags */
		$rawTags = $raw['tags'] ?? null;
		$itemTags = is_array($rawTags) ? self::sanitizeTags($rawTags) : [];
		$mergedTags = self::sanitizeTags([...$itemTags, ...$extraTags]);
		if ($mergedTags !== []) {
			$fields['tags'] = $mergedTags;
		}
		return $fields;
	}

	/**
	 * @param ParsedPlace $item
	 * @param list<array{name: string, normName: string, lat: ?float, lon: ?float, link: ?string}> $known
	 */
	private static function findDuplicate(array $item, array $known): ?string {
		$norm = self::normName($item['name']);
		$lat = $item['latitude'];
		$lon = $item['longitude'];
		$link = $item['link'];

		foreach ($known as $existing) {
			if ($link !== null && $existing['link'] !== null && $link === $existing['link']) {
				return $existing['name'];
			}
			$hasBothCoords = $lat !== null && $lon !== null && $existing['lat'] !== null && $existing['lon'] !== null;
			if ($norm === $existing['normName']) {
				if (!$hasBothCoords) {
					return $existing['name'];
				}
				if (Distance::metres($lat, $lon, $existing['lat'], $existing['lon']) <= self::SAME_NAME_RADIUS_M) {
					return $existing['name'];
				}
			} elseif ($hasBothCoords && Distance::metres($lat, $lon, $existing['lat'], $existing['lon']) <= self::SAME_SPOT_RADIUS_M) {
				return $existing['name'];
			}
		}
		return null;
	}

	private static function normName(string $name): string {
		return trim((string)preg_replace('/\s+/u', ' ', SearchText::fold($name)));
	}

	/**
	 * @param array<array-key, mixed> $raw
	 * @return list<string>
	 */
	private static function sanitizeTags(array $raw): array {
		$tags = [];
		$seen = [];
		/** @var mixed $entry */
		foreach ($raw as $entry) {
			if (!is_string($entry) || !mb_check_encoding($entry, 'UTF-8')) {
				continue;
			}
			$tag = trim($entry);
			if ($tag === '' || mb_strlen($tag) > PlaceValidator::MAX_TAG_LENGTH) {
				continue;
			}
			$key = mb_strtolower($tag);
			if (!isset($seen[$key])) {
				$seen[$key] = true;
				$tags[] = $tag;
				if (count($tags) >= PlaceValidator::MAX_TAGS) {
					break;
				}
			}
		}
		return $tags;
	}
}
