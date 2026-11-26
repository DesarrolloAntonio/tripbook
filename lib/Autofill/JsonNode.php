<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Autofill;

/**
 * Typed, null-safe reads from decoded JSON of services we do not control: a missing key or a
 * value of the wrong type gives null (or no items), never an error.
 */
final class JsonNode {
	/**
	 * @param array<array-key, mixed> $data
	 */
	public static function string(array $data, string|int ...$path): ?string {
		/** @var mixed $value */
		$value = self::at($data, ...$path);
		return is_string($value) && $value !== '' ? $value : null;
	}

	/**
	 * @param array<array-key, mixed> $data
	 */
	public static function float(array $data, string|int ...$path): ?float {
		/** @var mixed $value */
		$value = self::at($data, ...$path);
		return is_numeric($value) ? (float)$value : null;
	}

	/**
	 * @param array<array-key, mixed> $data
	 * @return list<array<array-key, mixed>> the children at the path that are objects or lists
	 */
	public static function children(array $data, string|int ...$path): array {
		$children = [];
		/** @var mixed $child */
		foreach (self::object($data, ...$path) ?? [] as $child) {
			if (is_array($child)) {
				$children[] = $child;
			}
		}
		return $children;
	}

	/**
	 * @param array<array-key, mixed> $data
	 * @return array<array-key, mixed>|null
	 */
	public static function object(array $data, string|int ...$path): ?array {
		/** @var mixed $node */
		$node = self::at($data, ...$path);
		return is_array($node) ? $node : null;
	}

	/**
	 * @param array<array-key, mixed> $data
	 */
	private static function at(array $data, string|int ...$path): mixed {
		/** @var mixed $node */
		$node = $data;
		foreach ($path as $step) {
			if (!is_array($node) || !array_key_exists($step, $node)) {
				return null;
			}
			/** @var mixed $node */
			$node = $node[$step];
		}
		return $node;
	}
}
