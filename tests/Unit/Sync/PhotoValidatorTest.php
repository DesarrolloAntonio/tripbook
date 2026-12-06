<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Unit\Sync;

use OCA\Tripbook\Exception\ValidationFailed;
use OCA\Tripbook\Sync\Uuid;
use OCA\Tripbook\Sync\Validator\PhotoValidator;
use PHPUnit\Framework\TestCase;

final class PhotoValidatorTest extends TestCase {
	private PhotoValidator $validator;
	private string $placeId;

	protected function setUp(): void {
		$this->validator = new PhotoValidator();
		$this->placeId = Uuid::v7();
	}

	/**
	 * @param array<string, mixed> $fields
	 * @return array<string, mixed>
	 */
	private function validated(array $fields): array {
		return $this->validator->validate(['placeId' => $this->placeId, ...$fields], null);
	}

	/**
	 * @param array<string, mixed> $fields
	 * @return array<string, string>
	 */
	private function errors(array $fields): array {
		try {
			$this->validated($fields);
		} catch (ValidationFailed $e) {
			return $e->errors;
		}
		$this->fail('Expected ValidationFailed');
	}

	public function testPositionIsAnIntegerThatFitsItsColumn(): void {
		$this->assertSame(PhotoValidator::MAX_POSITION, $this->validated(['position' => PhotoValidator::MAX_POSITION])['position']);
		foreach ([-1, PhotoValidator::MAX_POSITION + 1, '3', 1.5] as $position) {
			$this->assertSame(['position' => 'must be an integer from 0 to 2147483647'], $this->errors(['position' => $position]));
		}
	}

	public function testAttributionIsNullOrAtMost512Characters(): void {
		$this->assertNull($this->validated(['attribution' => null])['attribution']);
		$this->assertSame(str_repeat('é', 512), $this->validated(['attribution' => str_repeat('é', 512)])['attribution']);
		$this->assertArrayHasKey('attribution', $this->errors(['attribution' => str_repeat('a', 513)]));
		$this->assertArrayHasKey('attribution', $this->errors(['attribution' => 5]));
		$this->assertArrayHasKey('attribution', $this->errors(['attribution' => "\xff"]));
	}

	public function testSourceUrlFollowsTheUrlRules(): void {
		$this->assertNull($this->validated(['sourceUrl' => null])['sourceUrl']);
		$this->assertSame('https://es.wikipedia.org/wiki/Peñíscola', $this->validated(['sourceUrl' => 'https://es.wikipedia.org/wiki/Peñíscola'])['sourceUrl']);
		foreach (['ftp://example.org/a.jpg', 'example.org', 'https://example.org/a b', 'javascript:alert(1)'] as $bad) {
			$this->assertArrayHasKey('sourceUrl', $this->errors(['sourceUrl' => $bad]), $bad);
		}
	}

	public function testLinkIsNotAPhotoField(): void {
		$this->assertArrayHasKey('link', $this->errors(['link' => 'https://example.org']));
	}

	public function testDefaultsIncludeNullAttributionAndSourceUrl(): void {
		$this->assertSame(['position' => 0, 'caption' => null, 'attribution' => null, 'sourceUrl' => null], $this->validator->defaults());
	}
}
