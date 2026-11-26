<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Integration\Controller;

final class TagStatsTest extends OcsHttpTestCase {
	/**
	 * @param array<string, mixed> $fields
	 * @param ?string $as user to act as, the test user by default
	 * @return string the id of the created place
	 */
	private function createPlace(string $name, array $fields = [], ?string $as = null): string {
		$response = $this->request('POST', '/places', ['name' => $name, ...$fields], [], $as);
		$this->assertSame(201, $response['status'], json_encode($response['data']));
		/** @var string $id */
		$id = $response['data']['id'];
		return $id;
	}

	public function testTagsGroupCaseInsensitive(): void {
		$this->createPlace('A', ['tags' => ['Lake', 'forest']]);
		$this->createPlace('B', ['tags' => ['lake']]);
		$this->createPlace('C', ['tags' => ['LAKE']]);

		$response = $this->request('GET', '/tags');

		$this->assertSame(200, $response['status']);
		$this->assertSame([['tag' => 'lake', 'count' => 3], ['tag' => 'forest', 'count' => 1]], $response['data']);
	}

	public function testTagsShowTheMostFrequentSpelling(): void {
		$this->createPlace('A', ['tags' => ['Rural']]);
		$this->createPlace('B', ['tags' => ['Rural']]);
		$this->createPlace('C', ['tags' => ['rural']]);

		$this->assertSame([['tag' => 'Rural', 'count' => 3]], $this->request('GET', '/tags')['data']);
	}

	public function testNumericTagsAreListedAsStrings(): void {
		$this->createPlace('A', ['tags' => ['2024', '3', 'lake']]);
		$this->createPlace('B', ['tags' => ['2024', 'lake']]);

		$this->assertSame(
			[['tag' => '2024', 'count' => 2], ['tag' => 'lake', 'count' => 2], ['tag' => '3', 'count' => 1]],
			$this->request('GET', '/tags')['data'],
		);
	}

	public function testTagsOrderByCountThenName(): void {
		$this->createPlace('A', ['tags' => ['b', 'a', 'c']]);
		$this->createPlace('B', ['tags' => ['c']]);

		$tags = array_column($this->request('GET', '/tags')['data'], 'tag');

		$this->assertSame(['c', 'a', 'b'], $tags);
	}

	public function testTagsIgnoreDeletedAndOtherUsersPlaces(): void {
		$gone = $this->createPlace('Gone', ['tags' => ['gone']]);
		$this->createPlace('Foreign', ['tags' => ['foreign']], $this->otherUserId);
		$this->createPlace('Kept', ['tags' => ['kept']]);
		$this->request('DELETE', '/places/' . $gone);

		$this->assertSame([['tag' => 'kept', 'count' => 1]], $this->request('GET', '/tags')['data']);
	}

	public function testStatsCountsLiveOnly(): void {
		$gone = $this->createPlace('Gone', ['status' => 'visited', 'category' => 'hotel']);
		$this->createPlace('Planned hotel', ['category' => 'hotel']);
		$this->createPlace('Visited route', ['status' => 'visited', 'category' => 'route']);
		$this->createPlace('Planned hotel 2', ['category' => 'hotel']);
		$this->request('DELETE', '/places/' . $gone);

		$stats = $this->request('GET', '/stats');

		$this->assertSame(200, $stats['status']);
		$this->assertSame(['all' => 3, 'planned' => 2, 'visited' => 1, 'categories' => ['hotel' => 2, 'route' => 1], 'collections' => []], $stats['data']);
	}

	public function testStatsCountsCollectionsById(): void {
		$collection = $this->request('POST', '/collections', ['name' => 'Segovia']);
		$place = $this->createPlace('A');
		$other = $this->createPlace('B');
		$this->request('POST', '/memberships', ['placeId' => $place, 'collectionId' => $collection['data']['id']]);
		$this->request('POST', '/memberships', ['placeId' => $other, 'collectionId' => $collection['data']['id']]);
		$this->request('DELETE', '/places/' . $other);

		$this->assertSame([$collection['data']['id'] => 1], $this->request('GET', '/stats')['data']['collections']);
	}

	public function testStatsIsUserScoped(): void {
		$this->createPlace('Mine');
		$this->createPlace('Theirs', ['status' => 'visited'], $this->otherUserId);

		$stats = $this->request('GET', '/stats')['data'];

		$this->assertSame(1, $stats['all']);
		$this->assertSame(1, $stats['planned']);
		$this->assertSame(0, $stats['visited']);
	}

	public function testStatsOfNobodyAreZero(): void {
		$stats = $this->request('GET', '/stats')['data'];

		$this->assertSame(['all' => 0, 'planned' => 0, 'visited' => 0, 'categories' => [], 'collections' => []], $stats);
	}

	public function testStatsMapsAreJsonObjectsEvenWhenEmpty(): void {
		$body = $this->request('GET', '/stats')['body'];

		$this->assertStringContainsString('"categories":{}', $body);
		$this->assertStringContainsString('"collections":{}', $body);
	}
}
