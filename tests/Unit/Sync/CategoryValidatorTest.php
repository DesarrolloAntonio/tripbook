<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Unit\Sync;

use OCA\Tripbook\Exception\ValidationFailed;
use OCA\Tripbook\Sync\Validator\CategoryStyles;
use OCA\Tripbook\Sync\Validator\CategoryValidator;
use PHPUnit\Framework\TestCase;

final class CategoryValidatorTest extends TestCase {
	/**
	 * @param array<string, mixed> $fields
	 * @return array<string, string>
	 */
	private function errors(array $fields): array {
		try {
			(new CategoryValidator())->validate($fields, null);
		} catch (ValidationFailed $e) {
			return $e->errors;
		}
		return [];
	}

	public function testTheStylesAreReadFromTheListSharedWithTheWebInterface(): void {
		$file = json_decode((string)file_get_contents(__DIR__ . '/../../../img/category-styles.json'), true);
		$this->assertSame($file['icons'], CategoryStyles::icons());
		$this->assertSame($file['colors'], CategoryStyles::colors());
		$this->assertContains('silverware-fork-knife', CategoryStyles::icons());
		$this->assertGreaterThanOrEqual(10, count(CategoryStyles::colors()));
	}

	public function testNameIsTrimmedAndOneToSixtyFourCharacters(): void {
		$validator = new CategoryValidator();
		$this->assertSame(['name' => 'Restaurants'], $validator->validate(['name' => '  Restaurants '], null));
		$this->assertSame(str_repeat('é', 64), $validator->validate(['name' => str_repeat('é', 64)], null)['name']);

		$this->assertArrayHasKey('name', $this->errors(['name' => '   ']));
		$this->assertArrayHasKey('name', $this->errors(['name' => str_repeat('a', 65)]));
		$this->assertArrayHasKey('name', $this->errors(['name' => 5]));
		$this->assertSame(['name' => 'required'], $this->errors(['icon' => 'coffee']));
	}

	public function testIconAndColorMustBeKeysOfTheLists(): void {
		$validator = new CategoryValidator();
		$this->assertSame(['name' => 'Bars', 'icon' => 'glass-wine', 'color' => 'red'], $validator->validate(['name' => 'Bars', 'icon' => 'glass-wine', 'color' => 'red'], null));

		$errors = $this->errors(['name' => 'Bars', 'icon' => 'mdi-unknown', 'color' => '#ff0000']);
		$this->assertArrayHasKey('icon', $errors);
		$this->assertArrayHasKey('color', $errors);
		$this->assertArrayHasKey('icon', $this->errors(['name' => 'Bars', 'icon' => null]));
	}

	/** @return array<string, array{string}> */
	public static function emojis(): array {
		return [
			'with variation selector' => ['🍽️'],
			'plain' => ['🏖'],
			'flag' => ['🇪🇸'],
			'joined family' => ['👨‍👩‍👧'],
			'skin tone' => ['👍🏽'],
		];
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('emojis')]
	public function testAnEmojiCanBeTheIcon(string $emoji): void {
		$this->assertSame(['name' => 'Bars', 'icon' => $emoji], (new CategoryValidator())->validate(['name' => 'Bars', 'icon' => $emoji], null));
	}

	/** @return array<string, array{string}> */
	public static function notEmojis(): array {
		return [
			'letters' => ['ab'],
			'digit' => ['7'],
			'emoji with text' => ['🍷 wine'],
			'markup' => ['<b>'],
			'too long' => [str_repeat('🍷', 11)],
		];
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('notEmojis')]
	public function testOtherTextIsNotAnIcon(string $icon): void {
		$this->assertArrayHasKey('icon', $this->errors(['name' => 'Bars', 'icon' => $icon]));
	}

	public function testUnknownFieldsAreRejected(): void {
		$this->assertSame(['description' => 'unknown field'], $this->errors(['name' => 'Bars', 'description' => 'x']));
	}

	public function testNewCategoriesGetTheFirstIconAndColor(): void {
		$this->assertSame(['icon' => CategoryStyles::icons()[0], 'color' => CategoryStyles::colors()[0]], (new CategoryValidator())->defaults());
	}
}
