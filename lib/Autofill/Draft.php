<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Autofill;

use OCA\Tripbook\ResponseDefinitions;
use OCA\Tripbook\Sync\Validator\UrlField;

/**
 * A place draft being assembled from several sources: the place fields, where each came from,
 * photo suggestions and the pages it is based on. Fields are expected to be valid already
 * (PlaceValidator::validFields()).
 *
 * @psalm-import-type TripbookPhotoSuggestion from ResponseDefinitions
 * @psalm-import-type TripbookAutofillSource from ResponseDefinitions
 */
final class Draft {
	public const string OSM = 'osm';
	public const string WIKIPEDIA = 'wikipedia';
	public const string WIKIDATA = 'wikidata';
	public const string AI = 'ai';
	public const string COMMONS = 'commons';

	/** @var array<string, mixed> place field => value, defaults first */
	private array $fields = [
		'name' => '',
		'latitude' => null,
		'longitude' => null,
		'locationText' => null,
		'category' => CategoryMapper::DEFAULT_CATEGORY,
		'description' => null,
		'tags' => [],
		'link' => null,
	];
	/** @var array<string, self::OSM|self::WIKIPEDIA|self::WIKIDATA|self::AI> */
	private array $fieldSources = [];
	/** @var list<TripbookPhotoSuggestion> */
	private array $photoSuggestions = [];
	/** @var list<TripbookAutofillSource> */
	private array $sources = [];

	/**
	 * Sets the fields that have a value (null and [] leave the current one) and credits them to
	 * the source.
	 *
	 * @param array<string, mixed> $fields valid place fields
	 * @param self::OSM|self::WIKIPEDIA|self::WIKIDATA|self::AI $source
	 */
	public function fill(array $fields, string $source): void {
		/** @psalm-suppress MixedAssignment */
		foreach ($fields as $field => $value) {
			if ($value !== null && $value !== []) {
				$this->fields[$field] = $value;
				$this->fieldSources[$field] = $source;
			}
		}
	}

	/**
	 * Adds the AI's fields (none when it gave no usable reply) and credits it.
	 *
	 * @param array<string, mixed> $fields valid place fields
	 */
	public function fillFromAi(array $fields): void {
		if ($fields === []) {
			return;
		}
		$this->fill($fields, self::AI);
		$this->cite(self::AI, null);
	}

	/** @param list<TripbookPhotoSuggestion> $suggestions */
	public function suggestPhotos(array $suggestions): void {
		$this->photoSuggestions = $suggestions;
	}

	/**
	 * Lists a page the draft is based on.
	 *
	 * @param self::OSM|self::WIKIPEDIA|self::WIKIDATA|self::AI|self::COMMONS $kind
	 * @param string|null $url null for the AI, which has no page; a URL that is not a valid web
	 *                         URL (it comes from the web and is shown as a link) is left out too
	 */
	public function cite(string $kind, ?string $url): void {
		$this->sources[] = ['kind' => $kind, 'url' => UrlField::validOrNull($url)];
	}

	/**
	 * A draft stored with toArray() and sources(), to be continued.
	 *
	 * @param array<array-key, mixed> $stored toArray() of the draft
	 * @param array<array-key, mixed> $sources sources() of the draft
	 */
	public static function restore(array $stored, array $sources): self {
		$draft = new self();
		/** @var list<TripbookPhotoSuggestion> $photoSuggestions written by toArray() */
		$photoSuggestions = $stored['photoSuggestions'] ?? [];
		/** @var array<string, self::OSM|self::WIKIPEDIA|self::WIKIDATA|self::AI> $fieldSources written by toArray() */
		$fieldSources = $stored['fieldSources'] ?? [];
		$draft->photoSuggestions = $photoSuggestions;
		$draft->fieldSources = $fieldSources;
		/** @var list<TripbookAutofillSource> $sources written by sources() */
		$draft->sources = $sources;
		foreach (array_keys($draft->fields) as $field) {
			if (array_key_exists($field, $stored)) {
				/** @psalm-suppress MixedAssignment the stored value was valid when it was drafted */
				$draft->fields[$field] = $stored[$field];
			}
		}
		return $draft;
	}

	/**
	 * The draft as stored and returned by the API (TripbookAutofillDraft).
	 *
	 * @return array<string, mixed>
	 */
	public function toArray(): array {
		return [...$this->fields, 'photoSuggestions' => $this->photoSuggestions, 'fieldSources' => $this->fieldSources];
	}

	/** @return list<TripbookAutofillSource> */
	public function sources(): array {
		return $this->sources;
	}
}
