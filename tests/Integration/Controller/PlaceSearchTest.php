<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Integration\Controller;

/**
 * The provider as Nextcloud's unified search endpoint serves it: registration, routing and the
 * absolute URLs of the entries. What the search finds is covered by PlaceSearchProviderTest.
 */
final class PlaceSearchTest extends OcsHttpTestCase {
	private const string SEARCH = '/ocs/v2.php/search/providers/tripbook/search';

	/** @return array{status: int, data: array<string, mixed>} */
	private function search(string $query, ?string $user = null): array {
		$response = $this->request('GET', self::SEARCH . '?format=json&' . $query, null, [], $user);
		/** @var array<string, mixed> $data */
		$data = is_array($response['data']) ? $response['data'] : [];
		return ['status' => $response['status'], 'data' => $data];
	}

	/**
	 * @param array<string, mixed> $fields
	 * @return string the id of the created place
	 */
	private function createPlace(string $name, array $fields = [], ?string $user = null): string {
		$response = $this->request('POST', '/places', ['name' => $name, ...$fields], [], $user);
		$this->assertSame(201, $response['status'], $response['body']);
		return (string)$response['data']['id'];
	}

	public function testTheRouteServesTheUsersPlacesOnly(): void {
		$id = $this->createPlace('Lago de Sanabria', ['locationText' => 'Zamora', 'category' => 'place']);
		$this->createPlace('Lago ajeno', [], $this->otherUserId);

		$result = $this->search('term=lago');

		$this->assertSame(200, $result['status']);
		$this->assertSame('Tripbook', $result['data']['name']);
		/** @var list<array<string, mixed>> $entries */
		$entries = $result['data']['entries'];
		$this->assertCount(1, $entries);
		$this->assertSame('Lago de Sanabria', $entries[0]['title']);
		$this->assertSame('Zamora · Place', $entries[0]['subline']);
		$this->assertMatchesRegularExpression('#^http://localhost:\d+/index\.php/apps/tripbook/place/' . $id . '$#', (string)$entries[0]['resourceUrl']);
	}

	public function testTheRoutePagesWithTheCursor(): void {
		foreach (['Playa 1', 'Playa 2', 'Playa 3'] as $name) {
			$this->createPlace($name);
		}

		$first = $this->search('term=playa&limit=2')['data'];
		$this->assertTrue($first['isPaginated']);
		$second = $this->search('term=playa&limit=2&cursor=' . $first['cursor'])['data'];

		$titles = static fn (array $page): array => array_column($page['entries'], 'title');
		$this->assertSame(['Playa 1', 'Playa 2'], $titles($first));
		$this->assertSame(['Playa 3'], $titles($second));
		$this->assertFalse($second['isPaginated']);
	}

	public function testAnEmptyTermIsRefusedByNextcloud(): void {
		$this->assertSame(400, $this->search('term=')['status']);
	}
}
