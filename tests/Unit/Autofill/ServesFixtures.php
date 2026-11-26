<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Unit\Autofill;

use OCA\Tripbook\Http\JsonFetcher;

/**
 * Lets a test class answer public-service requests from recorded JSON files instead of the network.
 *
 * @psalm-require-extends \PHPUnit\Framework\TestCase
 */
trait ServesFixtures {
	/**
	 * @param array<string, string> $fixtureByUrlPart a request whose URL contains the key gets the
	 *                                                fixture file; any other request fails (null)
	 */
	private function fetcherServing(array $fixtureByUrlPart): JsonFetcher {
		$fetcher = $this->createMock(JsonFetcher::class);
		$fetcher->method('getFromPublicService')->willReturnCallback(
			static function (string $url) use ($fixtureByUrlPart): ?array {
				foreach ($fixtureByUrlPart as $urlPart => $file) {
					if (str_contains($url, $urlPart)) {
						return self::fixture($file);
					}
				}
				return null;
			},
		);
		return $fetcher;
	}

	/** @return array<array-key, mixed> */
	private static function fixture(string $file): array {
		$json = file_get_contents(__DIR__ . '/../../fixtures/autofill/' . $file);
		/** @var array<array-key, mixed> */
		return json_decode((string)$json, true, 16, JSON_THROW_ON_ERROR);
	}
}
