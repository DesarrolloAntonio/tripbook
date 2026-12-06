<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Integration\Controller;

use OCA\Tripbook\Sync\Uuid;

final class CategoryControllerTest extends OcsHttpTestCase {
	/**
	 * @param array<string, mixed> $fields
	 * @return array<string, mixed>
	 */
	private function createCategory(string $name, array $fields = [], ?string $user = null): array {
		$created = $this->request('POST', '/categories', ['name' => $name, ...$fields], [], $user);
		$this->assertSame(201, $created['status'], json_encode($created['data']));
		/** @var array<string, mixed> */
		return $created['data'];
	}

	/** @return array<string, mixed> */
	private function createPlace(string $name, string $category): array {
		$created = $this->request('POST', '/places', ['name' => $name, 'category' => $category]);
		$this->assertSame(201, $created['status'], json_encode($created['data']));
		/** @var array<string, mixed> */
		return $created['data'];
	}

	public function testCategoryCrudAndConflict(): void {
		$created = $this->createCategory('Restaurants', ['icon' => 'silverware-fork-knife', 'color' => 'red']);
		$id = (string)$created['id'];
		$this->assertTrue(Uuid::isV7($id));
		$this->assertSame(['name' => 'Restaurants', 'icon' => 'silverware-fork-knife', 'color' => 'red'], array_intersect_key($created, ['name' => 1, 'icon' => 1, 'color' => 1]));

		$this->assertSame(428, $this->request('PUT', '/categories/' . $id, ['name' => 'x'])['status']);
		$updated = $this->request('PUT', '/categories/' . $id, ['color' => 'green'], ['If-Match: "' . $created['version'] . '"']);
		$this->assertSame(200, $updated['status']);
		$this->assertSame('green', $updated['data']['color']);
		$this->assertSame(412, $this->request('PUT', '/categories/' . $id, ['color' => 'pink'], ['If-Match: "' . $created['version'] . '"'])['status']);
		$this->assertSame(400, $this->request('PUT', '/categories/' . $id, ['icon' => 'unknown'], ['If-Match: "' . $updated['data']['version'] . '"'])['status']);

		$this->createCategory('Bars');
		$names = static fn (array $r): array => array_column($r['data'], 'name');
		$this->assertSame(['Bars', 'Restaurants'], $names($this->request('GET', '/categories')));
		$this->assertSame(['Restaurants'], $names($this->request('GET', '/categories?limit=1&offset=1')));
		$accented = $this->createCategory('ábacos');
		$this->assertSame(['ábacos', 'Bars', 'Restaurants'], $names($this->request('GET', '/categories')), 'by name as a person reads it, on every database');
		$this->request('DELETE', '/categories/' . (string)$accented['id']);
		$this->assertSame([], $names($this->request('GET', '/categories', null, [], $this->otherUserId)));

		$this->assertSame(404, $this->request('GET', '/categories/' . $id, null, [], $this->otherUserId)['status']);
		$this->assertSame(404, $this->request('DELETE', '/categories/' . $id, null, [], $this->otherUserId)['status']);
		$this->assertSame(200, $this->request('DELETE', '/categories/' . $id)['status']);
		$this->assertSame(404, $this->request('GET', '/categories/' . $id)['status']);
		$this->assertSame(400, $this->request('POST', '/categories', ['name' => ''])['status']);
	}

	public function testDeletingACategoryMovesItsPlacesToGeneral(): void {
		$category = $this->createCategory('Viewpoints');
		$place = $this->createPlace('Mirador', (string)$category['id']);

		$deleted = $this->request('DELETE', '/categories/' . $category['id']);

		$this->assertSame(200, $deleted['status']);
		$after = $this->request('GET', '/places/' . $place['id']);
		$this->assertSame('general', $after['data']['category']);
		$this->assertSame('"' . $deleted['data']['version'] . '"', $after['headers']['etag']);
	}

	public function testPlacesTakeOnlyTheUsersOwnCategories(): void {
		$foreign = $this->createCategory('Theirs', [], $this->otherUserId);

		$rejected = $this->request('POST', '/places', ['name' => 'P', 'category' => $foreign['id']]);

		$this->assertSame(400, $rejected['status']);
		$this->assertArrayHasKey('category', $rejected['data']['errors']);
	}

	public function testPlacesAreFilteredAndCountedByCustomCategory(): void {
		$category = (string)$this->createCategory('Viewpoints')['id'];
		$this->createPlace('Mirador', $category);
		$this->createPlace('Hotel', 'hotel');

		$listed = $this->request('GET', '/places?category=' . $category);
		$this->assertSame(['Mirador'], array_column($listed['data'], 'name'));
		$this->assertSame([], $this->request('GET', '/places?category=' . Uuid::v7())['data']);
		$this->assertSame(400, $this->request('GET', '/places?category=nope')['status']);

		$counts = $this->request('GET', '/stats')['data']['categories'];
		$expected = [$category => 1, 'hotel' => 1];
		ksort($counts);
		ksort($expected);
		$this->assertSame($expected, $counts, 'whatever order the database groups them in');
	}
}
