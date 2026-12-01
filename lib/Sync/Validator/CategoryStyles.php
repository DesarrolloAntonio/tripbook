<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Sync\Validator;

/**
 * The icons and colours a custom category can have, as keys (an MDI icon name, a palette
 * colour name); clients draw them. The list lives in img/category-styles.json, which the web
 * interface reads too, so that both always offer the same keys. The first key of each list is
 * the default of a new category.
 */
final class CategoryStyles {
	private const string FILE = __DIR__ . '/../../../img/category-styles.json';

	/** @var array{icons: non-empty-list<string>, colors: non-empty-list<string>}|null */
	private static ?array $styles = null;

	/** @return non-empty-list<string> */
	public static function icons(): array {
		return self::styles()['icons'];
	}

	/** @return non-empty-list<string> */
	public static function colors(): array {
		return self::styles()['colors'];
	}

	/** @return array{icons: non-empty-list<string>, colors: non-empty-list<string>} */
	private static function styles(): array {
		if (self::$styles === null) {
			/** @var array{icons: non-empty-list<string>, colors: non-empty-list<string>} $styles a file of the app */
			$styles = json_decode((string)file_get_contents(self::FILE), true, 3, JSON_THROW_ON_ERROR);
			self::$styles = $styles;
		}
		return self::$styles;
	}
}
