<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Integration\Controller;

use OCA\Tripbook\Db\Travel;
use OCA\Tripbook\Db\TravelRepository;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\Server;

final class PlaceListTest extends OcsHttpTestCase {
	/**
	 * @param array<string, mixed> $fields
	 * @return string the id of the created place
	 */
	private function createPlace(string $name, array $fields = [], ?int $durationS = null, string $travelStatus = Travel::OK): string {
		$response = $this->request('POST', '/places', ['name' => $name, ...$fields]);
		$this->assertSame(201, $response['status'], json_encode($response['data']));
		/** @var string $id */
		$id = $response['data']['id'];
		if ($durationS !== null) {
			$this->storeTravel($id, $durationS, $travelStatus);
		}
		return $id;
	}

	private function backdateUpdates(): void {
		$qb = Server::get(IDBConnection::class)->getQueryBuilder();
		$qb->update('tripbook_places')
			->set('updated_at', $qb->createNamedParameter(new \DateTimeImmutable('-1 hour'), IQueryBuilder::PARAM_DATETIME_IMMUTABLE))
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($this->userId)))
			->executeStatement();
	}

	private function storeTravel(string $placeId, int $durationS, string $status): void {
		$travel = new Travel();
		$travel->placeId = $placeId;
		$travel->userId = $this->userId;
		$travel->durationS = $durationS;
		$travel->distanceM = $durationS * 10;
		$travel->status = $status;
		Server::get(TravelRepository::class)->insert($travel);
	}

	/**
	 * @return array{names: list<string>, headers: array<string, string>}
	 */
	private function list(string $query): array {
		$response = $this->request('GET', '/places' . $query);
		$this->assertSame(200, $response['status'], json_encode($response['data']));
		$this->assertIsArray($response['data']);
		return [
			'names' => array_values(array_map(static fn (mixed $row): string => (string)(is_array($row) ? $row['name'] : ''), $response['data'])),
			'headers' => $response['headers'],
		];
	}

	public function testSortTravelPutsUnknownLast(): void {
		$this->createPlace('Far', [], 3600);
		$this->createPlace('Unknown');
		$this->createPlace('Near', [], 1800);

		$this->assertSame(['Near', 'Far', 'Unknown'], $this->list('?sort=travel')['names']);
		$this->assertSame(['Far', 'Near', 'Unknown'], $this->list('?sort=travel&order=desc')['names']);
	}

	public function testMaxDriveExcludesUnknownAndReportsHidden(): void {
		$this->createPlace('Far', [], 3600);
		$this->createPlace('Unknown');
		$this->createPlace('Near', [], 1800);

		$list = $this->list('?maxDriveSeconds=3000');

		$this->assertSame(['Near'], $list['names']);
		$this->assertSame('1', $list['headers']['x-tripbook-hidden-no-travel']);
	}

	public function testHiddenCountHonoursTheOtherFilters(): void {
		$this->createPlace('Hotel without time', ['category' => 'hotel']);
		$this->createPlace('Lake without time', ['category' => 'place', 'tags' => ['lake']]);
		$this->createPlace('Other without time', ['category' => 'place']);

		$this->assertSame('1', $this->list('?maxDriveSeconds=3000&category=hotel')['headers']['x-tripbook-hidden-no-travel']);
		$this->assertSame('1', $this->list('?maxDriveSeconds=3000&tag=LAKE')['headers']['x-tripbook-hidden-no-travel']);
		$this->assertSame('3', $this->list('?maxDriveSeconds=3000')['headers']['x-tripbook-hidden-no-travel']);
	}

	public function testHiddenCountIsZeroWithoutDriveFilter(): void {
		$this->createPlace('Unknown');

		$this->assertSame('0', $this->list('')['headers']['x-tripbook-hidden-no-travel']);
	}

	public function testMinRating(): void {
		$this->createPlace('Unrated');
		$this->createPlace('Three', ['rating' => 3]);
		$this->createPlace('Five', ['rating' => 5]);

		$this->assertSame(['Five', 'Three'], $this->list('?minRating=3')['names']);
		$this->assertSame(['Five'], $this->list('?minRating=4')['names']);
	}

	public function testSortRatingDefaultsDescWithUnratedLast(): void {
		$this->createPlace('Unrated');
		$this->createPlace('Three', ['rating' => 3]);
		$this->createPlace('Five', ['rating' => 5]);

		$this->assertSame(['Five', 'Three', 'Unrated'], $this->list('?sort=rating')['names']);
		$this->assertSame(['Three', 'Five', 'Unrated'], $this->list('?sort=rating&order=asc')['names']);
	}

	public function testSortUpdatedDefaultsDesc(): void {
		$first = $this->createPlace('First');
		$this->createPlace('Second');
		// The time is stored to the second: both were created within it, and the update must come later.
		$this->backdateUpdates();
		$current = $this->request('GET', '/places/' . $first);
		$this->request('PUT', '/places/' . $first, ['rating' => 2], ['If-Match: ' . $current['headers']['etag']]);

		$this->assertSame(['First', 'Second'], $this->list('?sort=updated')['names']);
		$this->assertSame(['Second', 'First'], $this->list('?sort=updated&order=asc')['names']);
	}

	public function testNameIsTheDefaultSortAndOrderCanBeReversed(): void {
		$this->createPlace('B');
		$this->createPlace('A');

		$this->assertSame(['A', 'B'], $this->list('')['names']);
		$this->assertSame(['B', 'A'], $this->list('?order=desc')['names']);
	}

	public function testEqualSortKeysFallBackToIdSoPagesAreStable(): void {
		foreach (['a', 'b', 'c', 'd'] as $name) {
			$this->createPlace($name, ['rating' => 4]);
		}

		$pages = [...$this->list('?sort=rating&limit=2&offset=0')['names'], ...$this->list('?sort=rating&limit=2&offset=2')['names']];

		$this->assertSame(['a', 'b', 'c', 'd'], $pages);
	}

	public function testInvalidSortIs400(): void {
		foreach (['?sort=colour', '?order=sideways', '?minRating=0', '?minRating=6', '?minRating=x', '?maxDriveSeconds=-1', '?maxDriveSeconds=1.5'] as $query) {
			$this->assertSame(400, $this->request('GET', '/places' . $query)['status'], $query);
		}
	}

	public function testNamesSortAndAreFoundAsAPersonReadsThemOnEveryDatabase(): void {
		foreach (['Zaragoza', 'avila', 'Écija', 'Ávila', 'burgos'] as $name) {
			$this->createPlace($name);
		}
		$this->createPlace('Toledo', ['locationText' => 'Castilla-La Mancha', 'description' => 'La ciudad de las tres culturas, junto al Tajo. CAFÉ en Zocodover.']);

		$names = $this->list('?sort=name')['names'];
		$this->assertSame(['burgos', 'Écija', 'Toledo', 'Zaragoza'], array_slice($names, 2));
		$this->assertEqualsCanonicalizing(['avila', 'Ávila'], array_slice($names, 0, 2));
		$this->assertSame(array_reverse(array_slice($names, 2)), array_slice($this->list('?sort=name&order=desc')['names'], 0, 4));
		$this->assertSame(['burgos', 'Écija'], $this->list('?sort=name&limit=2&offset=2')['names'], 'pages are cut after sorting');

		$this->assertEqualsCanonicalizing(['avila', 'Ávila'], $this->list('?search=' . rawurlencode('ÁVILA'))['names']);
		$this->assertEqualsCanonicalizing(['avila', 'Ávila'], $this->list('?search=avila')['names'], 'accents do not matter');
		$this->assertSame(['Toledo'], $this->list('?search=' . rawurlencode('café'))['names'], 'description');
		$this->assertSame(['Toledo'], $this->list('?search=MANCHA')['names'], 'location text');
	}

	public function testItemIncludesTravel(): void {
		$this->createPlace('Known', [], 1800, Travel::OK);
		$this->createPlace('Unknown');

		/** @var list<array<string, mixed>> $rows */
		$rows = $this->request('GET', '/places?sort=name')['data'];

		$this->assertSame(['durationS' => 1800, 'distanceM' => 18000, 'status' => 'ok'], $rows[0]['travel']);
		$this->assertNull($rows[1]['travel']);
	}

	public function testTravelOfAnotherUserIsNotUsed(): void {
		$id = $this->createPlace('Mine');
		$travel = new Travel();
		$travel->placeId = $id;
		$travel->userId = $this->otherUserId;
		$travel->durationS = 100;
		$travel->distanceM = 1000;
		$travel->status = Travel::OK;
		Server::get(TravelRepository::class)->insert($travel);

		$this->assertNull($this->request('GET', '/places')['data'][0]['travel']);
		$this->assertSame(['Mine'], $this->list('?sort=travel')['names']);
		$this->assertSame([], $this->list('?maxDriveSeconds=3000')['names']);
	}

	public function testSqlPagedSortsReturnExactSlicesAndEmptyPastEnd(): void {
		$this->createPlace('Mid', ['rating' => 3], 1800);
		$this->createPlace('Best', ['rating' => 5], 3600);
		$this->createPlace('Near', ['rating' => 4], 600);
		$this->createPlace('Unknown');

		$this->assertSame(['Best', 'Near'], $this->list('?sort=rating&limit=2&offset=0')['names']);
		$this->assertSame(['Mid', 'Unknown'], $this->list('?sort=rating&limit=2&offset=2')['names']);
		$this->assertSame([], $this->list('?sort=rating&limit=2&offset=4')['names']);

		$this->assertSame(['Mid', 'Best'], $this->list('?sort=travel&limit=2&offset=1')['names']);
		$this->assertSame(['Unknown'], $this->list('?sort=travel&limit=2&offset=3')['names']);
	}

	public function testMultiTagAndFilterAndBackwardCompatibleTagParam(): void {
		$this->createPlace('Beach Only', ['tags' => ['beach']]);
		$this->createPlace('Family Beach', ['tags' => ['Beach', 'kids', 'parking']]);
		$this->createPlace('Kids Mountain', ['tags' => ['mountain', 'kids']]);

		$this->assertSame(['Beach Only', 'Family Beach'], $this->list('?tag=beach')['names']);
		$this->assertSame(['Beach Only', 'Family Beach'], $this->list('?tags[]=BEACH')['names']);
		$this->assertSame(['Family Beach'], $this->list('?tags[]=beach&tags[]=KIDS')['names']);
		$this->assertSame(['Family Beach'], $this->list('?tag=beach&tags[]=kids')['names']);
		$this->assertSame([], $this->list('?tags[]=beach&tags[]=mountain')['names']);
	}
}
