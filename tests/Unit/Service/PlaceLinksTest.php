<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Unit\Service;

use OCA\Tripbook\Service\PlaceLinks;
use OCA\Tripbook\Sync\Uuid;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PlaceLinksTest extends TestCase {
	private const string HOST = 'https://cloud.example.org/nextcloud';
	private const string ID = '0190a3f2-7c1e-7b52-9d3a-4f6e8a1b2c3d';

	private PlaceLinks $links;

	protected function setUp(): void {
		$generator = $this->createStub(IURLGenerator::class);
		$generator->method('getAbsoluteURL')->willReturnCallback(static fn (string $path): string => self::HOST . $path);
		$this->links = new PlaceLinks($generator);
	}

	/** @return iterable<string, array{string}> */
	public static function placeLinks(): iterable {
		yield 'list' => [self::HOST . '/apps/tripbook/place/' . self::ID];
		yield 'map' => [self::HOST . '/apps/tripbook/map/place/' . self::ID];
		yield 'front controller' => [self::HOST . '/index.php/apps/tripbook/place/' . self::ID];
		yield 'front controller on the map' => [self::HOST . '/index.php/apps/tripbook/map/place/' . self::ID];
		yield 'query and fragment' => [self::HOST . '/apps/tripbook/place/' . self::ID . '?tab=photos#top'];
		yield 'trailing slash' => [self::HOST . '/apps/tripbook/place/' . self::ID . '/'];
		yield 'trailing slash and query' => [self::HOST . '/apps/tripbook/map/place/' . self::ID . '/?tab=photos'];
		yield 'surrounding blanks' => ['  ' . self::HOST . '/apps/tripbook/place/' . self::ID . "\n"];
		yield 'upper case id' => [self::HOST . '/apps/tripbook/place/' . strtoupper(self::ID)];
	}

	#[DataProvider('placeLinks')]
	public function testRecognizesLinksToAPlace(string $text): void {
		$this->assertSame(self::ID, $this->links->placeIdIn($text));
	}

	/** @return iterable<string, array{string}> */
	public static function otherTexts(): iterable {
		yield 'another host' => ['https://elsewhere.example.com/nextcloud/apps/tripbook/place/' . self::ID];
		yield 'a host that only starts like ours' => [self::HOST . '.evil.example/apps/tripbook/place/' . self::ID];
		yield 'plain http' => ['http://cloud.example.org/nextcloud/apps/tripbook/place/' . self::ID];
		yield 'the form for a new place' => [self::HOST . '/apps/tripbook/place/new'];
		yield 'the edit form' => [self::HOST . '/apps/tripbook/place/' . self::ID . '/edit'];
		yield 'not an id' => [self::HOST . '/apps/tripbook/place/not-a-uuid-at-all-not-a-uuid-at-all'];
		yield 'an id of the wrong version' => [self::HOST . '/apps/tripbook/place/0190a3f2-7c1e-4b52-9d3a-4f6e8a1b2c3d'];
		yield 'another app' => [self::HOST . '/apps/notes/place/' . self::ID];
		yield 'the app itself' => [self::HOST . '/apps/tripbook/'];
		yield 'text around the link' => ['see ' . self::HOST . '/apps/tripbook/place/' . self::ID . ' now'];
		yield 'empty' => [''];
	}

	#[DataProvider('otherTexts')]
	public function testIgnoresEverythingElse(string $text): void {
		$this->assertNull($this->links->placeIdIn($text));
	}

	public function testGeneratedIdsAreRecognized(): void {
		$id = Uuid::v7();

		$this->assertSame($id, $this->links->placeIdIn(self::HOST . '/apps/tripbook/place/' . $id));
	}
}
