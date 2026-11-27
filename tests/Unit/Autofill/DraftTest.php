<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Unit\Autofill;

use OCA\Tripbook\Autofill\Draft;
use PHPUnit\Framework\TestCase;

final class DraftTest extends TestCase {
	public function testCitesOnlyValidWebUrls(): void {
		$draft = new Draft();

		$draft->cite(Draft::WIKIPEDIA, 'https://en.wikipedia.org/wiki/Eiffel_Tower');
		$draft->cite(Draft::WIKIDATA, 'javascript:alert(1)');
		$draft->cite(Draft::AI, null);

		$this->assertSame([
			['kind' => 'wikipedia', 'url' => 'https://en.wikipedia.org/wiki/Eiffel_Tower'],
			['kind' => 'wikidata', 'url' => null],
			['kind' => 'ai', 'url' => null],
		], $draft->sources());
	}

	public function testRestoredDraftContinuesWhereItWasStored(): void {
		$draft = new Draft();
		$draft->fill(['name' => 'Eiffel Tower', 'latitude' => 48.8584], Draft::OSM);
		$draft->cite(Draft::OSM, 'https://www.openstreetmap.org/');

		$restored = Draft::restore($draft->toArray(), $draft->sources());
		$restored->fillFromAi(['description' => 'An iron tower.']);

		$this->assertSame('Eiffel Tower', $restored->toArray()['name']);
		$this->assertSame('An iron tower.', $restored->toArray()['description']);
		$this->assertSame(['name' => 'osm', 'latitude' => 'osm', 'description' => 'ai'], $restored->toArray()['fieldSources']);
		$this->assertSame([['kind' => 'osm', 'url' => 'https://www.openstreetmap.org/'], ['kind' => 'ai', 'url' => null]], $restored->sources());
	}

	public function testNoAiFieldsLeaveTheDraftAsItIs(): void {
		$draft = new Draft();

		$draft->fillFromAi([]);

		$this->assertSame([], $draft->sources());
		$this->assertSame([], $draft->toArray()['fieldSources']);
	}
}
