<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Integration\Controller;

use OCA\Tripbook\Sync\Uuid;

final class CollectionMembershipControllerTest extends OcsHttpTestCase {
	public function testCollectionCrudAndConflict(): void {
		$created = $this->request('POST', '/collections', ['name' => 'Norte', 'description' => 'frio']);
		$this->assertSame(201, $created['status']);
		$id = (string)$created['data']['id'];
		$this->assertTrue(Uuid::isV7($id));
		$this->assertSame('"' . $created['data']['version'] . '"', $created['headers']['etag']);

		$this->assertSame(428, $this->request('PUT', '/collections/' . $id, ['name' => 'x'])['status']);
		$updated = $this->request('PUT', '/collections/' . $id, ['name' => 'Sur'], ['If-Match: "' . $created['data']['version'] . '"']);
		$this->assertSame(200, $updated['status']);
		$stale = $this->request('PUT', '/collections/' . $id, ['name' => 'Este'], ['If-Match: "' . $created['data']['version'] . '"']);
		$this->assertSame(412, $stale['status']);
		$this->assertSame($updated['data'], $stale['data']);

		$this->request('POST', '/collections', ['name' => 'Zona', 'description' => 'montaña']);
		$names = static fn (array $r): array => array_column($r['data'], 'name');
		$this->assertSame(['Sur', 'Zona'], $names($this->request('GET', '/collections')));
		$this->assertSame(['Zona'], $names($this->request('GET', '/collections?search=MONTA')));
		$this->assertSame(['Zona'], $names($this->request('GET', '/collections?limit=1&offset=1')));
		$this->request('POST', '/collections', ['name' => 'álava']);
		$this->assertSame(['álava', 'Sur', 'Zona'], $names($this->request('GET', '/collections')), 'by name as a person reads it, on every database');
		$this->assertSame(['álava'], $names($this->request('GET', '/collections?search=ALAVA')));
		$this->assertSame(['Zona'], $names($this->request('GET', '/collections?search=' . rawurlencode('MONTAÑA'))));

		$this->assertSame(404, $this->request('GET', '/collections/' . $id, null, [], $this->otherUserId)['status']);
		$this->assertSame(200, $this->request('DELETE', '/collections/' . $id)['status']);
		$this->assertSame(404, $this->request('GET', '/collections/' . $id)['status']);
		$this->assertSame(400, $this->request('POST', '/collections', ['name' => ''])['status']);
	}

	public function testMembershipLifecycle(): void {
		$place = $this->request('POST', '/places', ['name' => 'Lago'])['data'];
		$collection = $this->request('POST', '/collections', ['name' => 'Norte'])['data'];
		$body = ['placeId' => $place['id'], 'collectionId' => $collection['id']];

		$created = $this->request('POST', '/memberships', $body);
		$this->assertSame(201, $created['status'], json_encode($created['data']));
		$this->assertSame($body['placeId'], $created['data']['placeId']);
		$this->assertSame('"' . $created['data']['version'] . '"', $created['headers']['etag']);
		$id = (string)$created['data']['id'];

		$duplicate = $this->request('POST', '/memberships', $body);
		$this->assertSame(409, $duplicate['status']);
		$this->assertSame($created['data'], $duplicate['data'], 'the existing membership is returned');

		$this->assertSame($created['data'], $this->request('GET', '/memberships/' . $id)['data']);
		$this->assertCount(1, $this->request('GET', '/memberships')['data']);
		$this->assertCount(1, $this->request('GET', '/memberships?placeId=' . $place['id'])['data']);
		$this->assertCount(0, $this->request('GET', '/memberships?placeId=' . $collection['id'])['data']);
		$this->assertCount(1, $this->request('GET', '/memberships?collectionId=' . $collection['id'])['data']);
		$this->assertSame(400, $this->request('GET', '/memberships?placeId=nope')['status']);

		$this->assertSame(404, $this->request('GET', '/memberships/' . $id, null, [], $this->otherUserId)['status']);
		$this->assertSame(405, $this->request('PUT', '/memberships/' . $id, $body, ['If-Match: "1"'])['status'], 'no PUT route');

		$deleted = $this->request('DELETE', '/memberships/' . $id);
		$this->assertSame(200, $deleted['status']);
		$this->assertSame($id, $deleted['data']['id']);
		$this->assertSame(404, $this->request('GET', '/memberships/' . $id)['status']);
		$this->assertCount(0, $this->request('GET', '/memberships')['data']);
		$this->assertSame(201, $this->request('POST', '/memberships', $body)['status'], 'a pair can be added again after deleting it');
	}

	public function testTheListingsHoldOnlyTheRowsOfTheUserAsking(): void {
		$mine = $this->request('POST', '/collections', ['name' => 'Mine'])['data'];
		$theirPlace = $this->request('POST', '/places', ['name' => 'Theirs'], [], $this->otherUserId)['data'];
		$theirs = $this->request('POST', '/collections', ['name' => 'Theirs', 'description' => 'Mine too?'], [], $this->otherUserId)['data'];
		$theirMembership = $this->request('POST', '/memberships', ['placeId' => $theirPlace['id'], 'collectionId' => $theirs['id']], [], $this->otherUserId);
		$this->assertSame(201, $theirMembership['status']);

		$this->assertSame([$mine['id']], array_column($this->request('GET', '/collections')['data'], 'id'));
		$this->assertSame([$mine['id']], array_column($this->request('GET', '/collections?search=mine')['data'], 'id'));
		$this->assertSame([], $this->request('GET', '/memberships')['data']);
		$this->assertSame([], $this->request('GET', '/memberships?placeId=' . $theirPlace['id'])['data']);
		$this->assertSame([], $this->request('GET', '/memberships?collectionId=' . $theirs['id'])['data']);
		$this->assertSame([$theirMembership['data']['id']], array_column($this->request('GET', '/memberships', null, [], $this->otherUserId)['data'], 'id'));
	}

	public function testMembershipStatusMapping(): void {
		$place = $this->request('POST', '/places', ['name' => 'Lago'])['data'];
		$collection = $this->request('POST', '/collections', ['name' => 'Norte'])['data'];
		$this->assertSame(400, $this->request('POST', '/memberships', ['placeId' => $place['id']])['status'], 'collectionId required');
		$this->assertSame(404, $this->request('POST', '/memberships', ['placeId' => Uuid::v7(), 'collectionId' => $collection['id']])['status'], 'unknown place');
		$this->assertSame(404, $this->request('POST', '/memberships', ['placeId' => $place['id'], 'collectionId' => $collection['id']], [], $this->otherUserId)['status'], 'other user\'s ids');
		$this->assertSame(400, $this->request('POST', '/memberships', ['id' => 'bad', 'placeId' => $place['id'], 'collectionId' => $collection['id']])['status']);
	}

	public function testDeletingAPlaceRemovesItsMembershipsFromTheListing(): void {
		$place = $this->request('POST', '/places', ['name' => 'Lago'])['data'];
		$collection = $this->request('POST', '/collections', ['name' => 'Norte'])['data'];
		$this->request('POST', '/memberships', ['placeId' => $place['id'], 'collectionId' => $collection['id']]);
		$this->request('DELETE', '/places/' . $place['id']);
		$this->assertCount(0, $this->request('GET', '/memberships')['data']);
	}

	public function testPostWithTombstoneIdIs404(): void {
		$place = $this->request('POST', '/places', ['name' => 'Lago'])['data'];
		$collection = $this->request('POST', '/collections', ['name' => 'Norte'])['data'];
		$membershipId = Uuid::v7();
		$this->assertSame(201, $this->request('POST', '/memberships', ['id' => $membershipId, 'placeId' => $place['id'], 'collectionId' => $collection['id']])['status']);
		$this->assertSame(200, $this->request('DELETE', '/memberships/' . $membershipId)['status']);
		$this->assertSame(404, $this->request('POST', '/memberships', ['id' => $membershipId, 'placeId' => $place['id'], 'collectionId' => $collection['id']])['status']);

		$this->assertSame(200, $this->request('DELETE', '/collections/' . $collection['id'])['status']);
		$this->assertSame(404, $this->request('POST', '/collections', ['id' => $collection['id'], 'name' => 'Otra'])['status']);
	}
}
