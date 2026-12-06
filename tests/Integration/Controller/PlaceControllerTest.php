<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Integration\Controller;

use OCA\Tripbook\Sync\Uuid;

final class PlaceControllerTest extends OcsHttpTestCase {
	/**
	 * @param array<string, mixed> $fields
	 * @return array<string, mixed> the created place
	 */
	private function createPlace(array $fields): array {
		$response = $this->request('POST', '/places', $fields);
		$this->assertSame(201, $response['status'], json_encode($response['data']));
		/** @var array<string, mixed> $place */
		$place = $response['data'];
		return $place;
	}

	/** @return list<string> names of the listed places */
	private function names(string $query = ''): array {
		$response = $this->request('GET', '/places' . $query);
		$this->assertSame(200, $response['status']);
		$this->assertIsArray($response['data']);
		return array_values(array_map(static fn (mixed $row): string => (string)(is_array($row) ? $row['name'] : ''), $response['data']));
	}

	public function testCrudRoundTrip(): void {
		$id = Uuid::v7();
		$created = $this->request('POST', '/places', ['id' => $id, 'name' => 'Lago', 'tags' => ['agua'], 'latitude' => 40.5, 'longitude' => -3.5]);
		$this->assertSame(201, $created['status']);
		$this->assertSame($id, $created['data']['id']);
		$this->assertSame(['agua'], $created['data']['tags']);
		$this->assertSame('"' . $created['data']['version'] . '"', $created['headers']['etag']);

		$read = $this->request('GET', '/places/' . $id);
		$this->assertSame(200, $read['status']);
		$this->assertSame($created['data'], $read['data']);
		$this->assertSame($created['headers']['etag'], $read['headers']['etag']);

		$updated = $this->request('PUT', '/places/' . $id, ['name' => 'Gran lago', 'rating' => 4], ['If-Match: ' . $read['headers']['etag']]);
		$this->assertSame(200, $updated['status'], json_encode($updated['data']));
		$this->assertSame('Gran lago', $updated['data']['name']);
		$this->assertSame(4, $updated['data']['rating']);
		$this->assertSame(['agua'], $updated['data']['tags'], 'fields not sent are untouched');
		$this->assertGreaterThan($created['data']['version'], $updated['data']['version']);
		$this->assertSame('"' . $updated['data']['version'] . '"', $updated['headers']['etag']);

		$deleted = $this->request('DELETE', '/places/' . $id);
		$this->assertSame(200, $deleted['status']);
		$this->assertGreaterThan($updated['data']['version'], $deleted['data']['version']);
		$this->assertSame($id, $deleted['data']['id']);

		$this->assertSame(404, $this->request('GET', '/places/' . $id)['status'], 'a tombstone is gone');
		$this->assertSame([], $this->names(), 'lists exclude tombstones');
		$this->assertSame(404, $this->request('DELETE', '/places/' . $id)['status']);
		$this->assertSame(404, $this->request('PUT', '/places/' . $id, ['name' => 'x'], ['If-Match: "1"'])['status']);
	}

	public function testPutWithoutIfMatchIs428(): void {
		$place = $this->createPlace(['name' => 'Lago']);
		$response = $this->request('PUT', '/places/' . $place['id'], ['name' => 'Otro']);
		$this->assertSame(428, $response['status']);
		$this->assertSame('Lago', $this->request('GET', '/places/' . $place['id'])['data']['name']);
	}

	public function testIfMatchFormats(): void {
		$place = $this->createPlace(['name' => 'Lago']);
		$version = (int)$place['version'];
		$quoted = $this->request('PUT', '/places/' . $place['id'], ['rating' => 3], ['If-Match: "' . $version . '"']);
		$this->assertSame(200, $quoted['status']);
		$this->assertSame(200, $this->request('PUT', '/places/' . $place['id'], ['rating' => 2], ['If-Match: ' . $quoted['data']['version']])['status'], 'bare integer');
		foreach (['*', 'W/"1"', '"abc"', '"1", "2"', '-1', '""', '1.5'] as $bad) {
			$this->assertSame(400, $this->request('PUT', '/places/' . $place['id'], ['rating' => 1], ['If-Match: ' . $bad])['status'], $bad);
		}
	}

	public function testStaleIfMatchIs412AndChangesNothing(): void {
		$place = $this->createPlace(['name' => 'Lago', 'description' => 'd']);
		$id = (string)$place['id'];
		$first = $this->request('PUT', '/places/' . $id, ['name' => 'Servidor'], ['If-Match: "' . $place['version'] . '"']);
		$this->assertSame(200, $first['status']);

		// Stale base, one field conflicts (name), one does not (description): nothing is applied.
		$stale = $this->request('PUT', '/places/' . $id, ['name' => 'Cliente', 'description' => 'nueva'], ['If-Match: "' . $place['version'] . '"']);
		$this->assertSame(412, $stale['status']);
		$this->assertSame($first['data'], $stale['data'], 'the body is the current entity');
		$this->assertSame($first['headers']['etag'], $stale['headers']['etag']);

		$after = $this->request('GET', '/places/' . $id);
		$this->assertSame($first['data'], $after['data']);
		$this->assertSame('d', $after['data']['description']);
	}

	public function testServerGeneratesUuidV7WhenMissing(): void {
		$place = $this->createPlace(['name' => 'Sin id']);
		$this->assertIsString($place['id']);
		$this->assertTrue(Uuid::isV7($place['id']), $place['id']);
		$other = $this->createPlace(['name' => 'Sin id']);
		$this->assertNotSame($place['id'], $other['id']);
	}

	public function testPostStatusMapping(): void {
		$id = Uuid::v7();
		$this->createPlace(['id' => $id, 'name' => 'A']);
		$this->assertSame(409, $this->request('POST', '/places', ['id' => $id, 'name' => 'B'])['status'], 'existing id');
		$this->assertSame('A', $this->request('GET', '/places/' . $id)['data']['name']);

		$this->assertSame(400, $this->request('POST', '/places', ['id' => 'nope', 'name' => 'B'])['status'], 'invalid id');
		$invalid = $this->request('POST', '/places', ['name' => '']);
		$this->assertSame(400, $invalid['status']);
		$this->assertArrayHasKey('name', $invalid['data']['errors']);
		$this->assertSame(400, $this->request('POST', '/places', ['name' => 'B', 'color' => 'red'])['status'], 'unknown field');
		$numbered = $this->request('POST', '/places', ['name' => 'B', '7' => 'red']);
		$this->assertSame(400, $numbered['status'], 'a field named like a number');
		$this->assertSame(['fields' => 'field names must not be numbers'], $numbered['data']['errors']);
		$current = $this->request('GET', '/places/' . $id);
		$this->assertSame(400, $this->request('PUT', '/places/' . $id, ['rating' => 9], ['If-Match: ' . $current['headers']['etag']])['status']);
		$this->assertSame(404, $this->request('GET', '/places/not-an-id')['status']);
	}

	public function testPostWithTombstoneIdIs404(): void {
		$id = Uuid::v7();
		$this->createPlace(['id' => $id, 'name' => 'A']);
		$this->assertSame(200, $this->request('DELETE', '/places/' . $id)['status']);
		$this->assertSame(404, $this->request('POST', '/places', ['id' => $id, 'name' => 'B'])['status']);
		$this->assertSame(404, $this->request('GET', '/places/' . $id)['status'], 'still a tombstone');
	}

	public function testReadOnlyFieldsInTheBodyAreIgnored(): void {
		$place = $this->createPlace(['name' => 'Lago']);
		$response = $this->request('PUT', '/places/' . $place['id'], $place, ['If-Match: "' . $place['version'] . '"']);
		$this->assertSame(200, $response['status'], json_encode($response['data']));
		$this->assertSame($place['version'], $response['data']['version'], 'a PUT of the unchanged entity is a no-op');
	}

	public function testOtherUsersPlaceIs404(): void {
		$place = $this->createPlace(['name' => 'Privado']);
		$id = (string)$place['id'];
		$this->assertSame(404, $this->request('GET', '/places/' . $id, null, [], $this->otherUserId)['status']);
		$this->assertSame(404, $this->request('PUT', '/places/' . $id, ['name' => 'x'], ['If-Match: "' . $place['version'] . '"'], $this->otherUserId)['status']);
		$this->assertSame(404, $this->request('DELETE', '/places/' . $id, null, [], $this->otherUserId)['status']);
		$this->assertSame(404, $this->request('POST', '/places', ['id' => $id, 'name' => 'robo'], [], $this->otherUserId)['status'], 'does not reveal that the id exists');
		$this->assertSame([], $this->request('GET', '/places', null, [], $this->otherUserId)['data']);
		$this->assertSame('Privado', $this->request('GET', '/places/' . $id)['data']['name']);
	}

	public function testSearchAndFilters(): void {
		$collection = $this->request('POST', '/collections', ['name' => 'Norte']);
		$this->assertSame(201, $collection['status']);
		$other = $this->request('POST', '/collections', ['name' => 'Sur']);

		$hotel = $this->createPlace(['name' => 'Mountain Lodge', 'category' => 'hotel', 'tags' => ['Sauna', 'cabin'], 'locationText' => 'Alpine Valley', 'description' => 'Spa 100% included']);
		$lago = $this->createPlace(['name' => 'Lago Azul', 'category' => 'place', 'status' => 'visited', 'tags' => ['agua'], 'description' => 'baño_libre']);
		$this->createPlace(['name' => 'Cañón', 'category' => 'place', 'locationText' => 'Burgos']);
		$gone = $this->createPlace(['name' => 'Hotel Borrado', 'category' => 'hotel']);
		$this->assertSame(200, $this->request('DELETE', '/places/' . $gone['id'])['status']);

		$this->assertSame(201, $this->request('POST', '/memberships', ['placeId' => $hotel['id'], 'collectionId' => $collection['data']['id']])['status']);
		$this->assertSame(201, $this->request('POST', '/memberships', ['placeId' => $lago['id'], 'collectionId' => $other['data']['id']])['status']);
		$dead = $this->request('POST', '/memberships', ['placeId' => $lago['id'], 'collectionId' => $collection['data']['id']]);
		$this->assertSame(200, $this->request('DELETE', '/memberships/' . $dead['data']['id'])['status']);

		$this->assertSame(['Cañón', 'Lago Azul', 'Mountain Lodge'], $this->names(), 'ordered by name, no tombstones');
		$this->assertSame(['Mountain Lodge'], $this->names('?category=hotel'));
		$this->assertSame(['Lago Azul'], $this->names('?status=visited'));
		$this->assertSame(['Mountain Lodge'], $this->names('?collection=' . $collection['data']['id']), 'live memberships only');
		$this->assertSame(['Lago Azul'], $this->names('?collection=' . $other['data']['id']));
		$this->assertSame(['Mountain Lodge'], $this->names('?tag=SAUNA'), 'tag: exact, case-insensitive');
		$this->assertSame([], $this->names('?tag=sau'));
		$this->assertSame(['Lago Azul', 'Mountain Lodge'], $this->names('?search=L'), 'name, case-insensitive');
		$this->assertSame(['Mountain Lodge'], $this->names('?search=alPINE'), 'locationText');
		$this->assertSame(['Mountain Lodge'], $this->names('?search=spa'), 'description');
		$this->assertSame(['Mountain Lodge'], $this->names('?search=' . rawurlencode('100%')), '% is literal');
		$this->assertSame(['Lago Azul'], $this->names('?search=' . rawurlencode('o_l')), '_ is literal');
		$this->assertSame(['Mountain Lodge'], $this->names('?search=' . rawurlencode('%')), '% alone matches only the literal %');
		$this->assertSame(['Lago Azul'], $this->names('?category=place&status=visited&tag=agua&search=azul'), 'filters combine');
		$this->assertSame([], $this->names('?category=hotel&status=visited'));
	}

	public function testPagination(): void {
		foreach (['a', 'b', 'c', 'd', 'e'] as $name) {
			$this->createPlace(['name' => $name, 'tags' => $name === 'a' || $name === 'c' || $name === 'e' ? ['x'] : []]);
		}
		$this->assertSame(['a', 'b'], $this->names('?limit=2'));
		$this->assertSame(['c', 'd'], $this->names('?limit=2&offset=2'));
		$this->assertSame(['e'], $this->names('?limit=2&offset=4'));
		$this->assertSame([], $this->names('?offset=9'));
		// With the tag filter (applied after the database), pages are of matching rows.
		$this->assertSame(['a', 'c'], $this->names('?tag=x&limit=2'));
		$this->assertSame(['e'], $this->names('?tag=x&limit=2&offset=2'));
		foreach (['limit=0', 'limit=501', 'limit=abc', 'offset=-1', 'offset=1.5', 'category=bogus', 'status=bogus', 'collection=nope'] as $bad) {
			$this->assertSame(400, $this->request('GET', '/places?' . $bad)['status'], $bad);
		}
	}
}
