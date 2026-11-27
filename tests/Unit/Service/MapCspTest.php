<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Unit\Service;

use OCA\Tripbook\ConfigLexicon;
use OCA\Tripbook\Service\MapCsp;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;

final class MapCspTest extends TestCase {
	/** @param array<string, string> $values app config values; missing keys read as their default */
	private function policy(array $values = []): string {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default): string => $values[$key] ?? $default,
		);
		return (new MapCsp($config))->build()->buildPolicy();
	}

	/** @return list<string> the sources of one CSP directive, e.g. "img-src" */
	private function sources(string $policy, string $directive): array {
		foreach (explode(';', $policy) as $part) {
			$words = explode(' ', trim($part));
			if (array_shift($words) === $directive) {
				return $words;
			}
		}
		return [];
	}

	public function testDefaultStyleAllowsTheOpenFreeMapHost(): void {
		$policy = $this->policy();

		foreach (['connect-src', 'img-src', 'font-src'] as $directive) {
			$this->assertContains('tiles.openfreemap.org', $this->sources($policy, $directive), $directive);
		}
	}

	public function testCustomStyleAndExtraDomainsAreAllowedAndTheDefaultIsNot(): void {
		$policy = $this->policy([
			ConfigLexicon::MAP_STYLE_URL => 'https://maps.example.org/style.json',
			ConfigLexicon::MAP_EXTRA_DOMAINS => 'tiles.example.net  fonts.example.com',
		]);

		$connect = $this->sources($policy, 'connect-src');
		foreach (['maps.example.org', 'tiles.example.net', 'fonts.example.com'] as $host) {
			$this->assertContains($host, $connect);
		}
		$this->assertNotContains('tiles.openfreemap.org', $connect);
	}

	public function testStylePortIsKept(): void {
		$policy = $this->policy([ConfigLexicon::MAP_STYLE_URL => 'http://tiles.internal:8080/style.json']);

		$this->assertContains('tiles.internal:8080', $this->sources($policy, 'connect-src'));
	}

	public function testInvalidHostsAreIgnored(): void {
		$policy = $this->policy([
			ConfigLexicon::MAP_STYLE_URL => 'not a url',
			ConfigLexicon::MAP_EXTRA_DOMAINS => "good.example.net bad;host evil.com;script-src 'unsafe-eval' https://ok.example.net/path",
		]);

		$connect = $this->sources($policy, 'connect-src');
		$this->assertContains('good.example.net', $connect);
		$this->assertContains('ok.example.net', $connect);
		$this->assertNotContains('bad;host', $connect);
		$this->assertStringNotContainsString('unsafe-eval', $policy);
		$this->assertStringNotContainsString('evil.com', $policy);
	}

	public function testWorkersMayRunFromTheAppAndCommonsImagesLoad(): void {
		$policy = $this->policy();

		$this->assertContains("'self'", $this->sources($policy, 'worker-src'));
		$this->assertContains('upload.wikimedia.org', $this->sources($policy, 'img-src'));
		$this->assertContains('thumb.wikimedia.org', $this->sources($policy, 'img-src'), 'Commons serves the suggestion thumbnails from there');
		$this->assertNotContains('upload.wikimedia.org', $this->sources($policy, 'connect-src'));
	}
}
