<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Autofill;

/**
 * The statements of a Wikidata item that Tripbook uses.
 */
final readonly class WikidataEntity {
	private const string COORDINATES = 'P625';
	private const string WEBSITE = 'P856';
	private const string IMAGE = 'P18';
	private const string COMMONS_CATEGORY = 'P373';
	private const string INSTANCE_OF = 'P31';

	private const string RANK_PREFERRED = 'preferred';
	private const string RANK_DEPRECATED = 'deprecated';

	/** Where a statement keeps its value. */
	private const array VALUE = ['mainsnak', 'datavalue', 'value'];

	/**
	 * @param list<string> $instanceOf
	 */
	public function __construct(
		public ?string $website,
		public ?float $lat,
		public ?float $lon,
		public array $instanceOf,
		public ?string $commonsCategory,
		public ?string $mainImage,
	) {
	}

	/**
	 * @param array<array-key, mixed> $entityData the decoded Special:EntityData document
	 */
	public static function fromEntityData(array $entityData, string $id): ?self {
		$claims = JsonNode::object($entityData, 'entities', $id, 'claims');
		if ($claims === null) {
			return null;
		}
		$coordinates = self::statements($claims, self::COORDINATES)[0] ?? [];

		return new self(
			website: self::firstString($claims, self::WEBSITE),
			lat: JsonNode::float($coordinates, ...[...self::VALUE, 'latitude']),
			lon: JsonNode::float($coordinates, ...[...self::VALUE, 'longitude']),
			instanceOf: self::itemIds($claims, self::INSTANCE_OF),
			commonsCategory: self::firstString($claims, self::COMMONS_CATEGORY),
			mainImage: self::firstString($claims, self::IMAGE),
		);
	}

	/**
	 * @param array<array-key, mixed> $claims
	 */
	private static function firstString(array $claims, string $property): ?string {
		$statement = self::statements($claims, $property)[0] ?? [];
		return JsonNode::string($statement, ...self::VALUE);
	}

	/**
	 * @param array<array-key, mixed> $claims
	 * @return list<string>
	 */
	private static function itemIds(array $claims, string $property): array {
		$ids = [];
		foreach (self::statements($claims, $property) as $statement) {
			$id = JsonNode::string($statement, ...[...self::VALUE, 'id']);
			if ($id !== null) {
				$ids[] = $id;
			}
		}
		return $ids;
	}

	/**
	 * The statements of a property that hold: the preferred ones when there are any, else the
	 * others, never the deprecated ones (known to be wrong).
	 *
	 * @param array<array-key, mixed> $claims
	 * @return list<array<array-key, mixed>>
	 */
	private static function statements(array $claims, string $property): array {
		$current = array_values(array_filter(
			JsonNode::children($claims, $property),
			static fn (array $statement): bool => JsonNode::string($statement, 'rank') !== self::RANK_DEPRECATED,
		));
		$preferred = array_values(array_filter(
			$current,
			static fn (array $statement): bool => JsonNode::string($statement, 'rank') === self::RANK_PREFERRED,
		));
		return $preferred !== [] ? $preferred : $current;
	}
}
