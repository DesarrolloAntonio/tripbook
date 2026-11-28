<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Unit\Autofill;

use OCA\Tripbook\Autofill\WikidataEntity;
use PHPUnit\Framework\TestCase;

final class WikidataEntityTest extends TestCase {
	public function testPreferredStatementsWinOverNormalOnes(): void {
		$entity = $this->entity(['P856' => [
			$this->statement('normal', 'https://old.example.org'),
			$this->statement('preferred', 'https://new.example.org'),
		]]);

		$this->assertSame('https://new.example.org', $entity->website);
	}

	public function testDeprecatedStatementsAreIgnored(): void {
		$entity = $this->entity([
			'P856' => [$this->statement('deprecated', 'https://wrong.example.org'), $this->statement('normal', 'https://right.example.org')],
			'P18' => [$this->statement('deprecated', 'Wrong.jpg')],
		]);

		$this->assertSame('https://right.example.org', $entity->website);
		$this->assertNull($entity->mainImage);
	}

	public function testOnlyThePreferredItemsOfAPropertyAreKept(): void {
		$entity = $this->entity(['P31' => [
			$this->statement('normal', ['id' => 'Q1']),
			$this->statement('preferred', ['id' => 'Q2']),
			$this->statement('deprecated', ['id' => 'Q3']),
		]]);

		$this->assertSame(['Q2'], $entity->instanceOf);
	}

	public function testCoordinatesFollowTheSameRule(): void {
		$entity = $this->entity(['P625' => [
			$this->statement('deprecated', ['latitude' => 1.0, 'longitude' => 2.0]),
			$this->statement('normal', ['latitude' => 40.5, 'longitude' => -3.5]),
		]]);

		$this->assertSame(40.5, $entity->lat);
		$this->assertSame(-3.5, $entity->lon);
	}

	/**
	 * @param array<string, list<array<string, mixed>>> $claims
	 */
	private function entity(array $claims): WikidataEntity {
		$entity = WikidataEntity::fromEntityData(['entities' => ['Q9' => ['claims' => $claims]]], 'Q9');
		$this->assertNotNull($entity);
		return $entity;
	}

	/**
	 * @return array<string, mixed>
	 */
	private function statement(string $rank, mixed $value): array {
		return ['rank' => $rank, 'mainsnak' => ['datavalue' => ['value' => $value]]];
	}
}
