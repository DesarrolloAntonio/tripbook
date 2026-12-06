<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Integration\Controller;

use OCA\Tripbook\Service\PhotoFiles;
use OCA\Tripbook\Sync\Uuid;
use OCA\Tripbook\UserMigration\PhotoFileLinker;
use OCP\Files\IRootFolder;
use OCP\Server;

final class PhotoRestTest extends OcsHttpTestCase {
	private function createPlace(?string $as = null): string {
		$response = $this->request('POST', '/places', ['name' => 'Place'], [], $as);
		$this->assertSame(201, $response['status'], json_encode($response['data']));
		/** @var string $id */
		$id = $response['data']['id'];
		return $id;
	}

	/**
	 * @param array<string, mixed> $fields
	 * @return array<string, mixed> the created photo
	 */
	private function createPhoto(string $placeId, array $fields = []): array {
		$response = $this->request('POST', '/places/' . $placeId . '/photos', $fields);
		$this->assertSame(201, $response['status'], json_encode($response['data']));
		/** @var array<string, mixed> $photo */
		$photo = $response['data'];
		return $photo;
	}

	/** @return list<string> ids of the photos listed for the place */
	private function listedIds(string $placeId): array {
		$response = $this->request('GET', '/places/' . $placeId . '/photos');
		$this->assertSame(200, $response['status']);
		$this->assertIsArray($response['data']);
		return array_values(array_map(static fn (mixed $row): string => (string)(is_array($row) ? $row['id'] : ''), $response['data']));
	}

	private static function png(): string {
		$image = imagecreatetruecolor(300, 200);
		imagefill($image, 0, 0, 0x3366cc);
		ob_start();
		imagepng($image);
		return (string)ob_get_clean();
	}

	public function testListOrderedByPosition(): void {
		$place = $this->createPlace();
		$third = (string)$this->createPhoto($place, ['position' => 2])['id'];
		$first = (string)$this->createPhoto($place, ['position' => 0])['id'];
		$second = (string)$this->createPhoto($place, ['position' => 1])['id'];
		$otherPlace = $this->createPlace();
		$this->createPhoto($otherPlace);

		$this->assertSame([$first, $second, $third], $this->listedIds($place));
	}

	public function testCreateThenUploadContent(): void {
		$place = $this->createPlace();
		$created = $this->request('POST', '/places/' . $place . '/photos', ['caption' => 'Lake', 'attribution' => 'Jane Doe, CC BY-SA 4.0', 'sourceUrl' => 'https://example.org/lake.jpg']);
		$this->assertSame(201, $created['status']);
		$this->assertSame('"' . $created['data']['version'] . '"', $created['headers']['etag']);
		$this->assertSame($place, $created['data']['placeId']);
		$this->assertNull($created['data']['fileId']);
		$id = $created['data']['id'];

		$upload = $this->request('PUT', '/photos/' . $id . '/content', self::png(), ['Content-Type: image/png']);
		$this->assertSame(200, $upload['status'], json_encode($upload['data']));

		$listed = $this->request('GET', '/places/' . $place . '/photos')['data'];
		$this->assertIsArray($listed);
		$this->assertSame($id, $listed[0]['id']);
		$this->assertIsInt($listed[0]['fileId']);
		$this->assertSame('Jane Doe, CC BY-SA 4.0', $listed[0]['attribution']);
		$this->assertSame('https://example.org/lake.jpg', $listed[0]['sourceUrl']);
	}

	public function testAPhotoWhoseFileIsGoneIsListedWithoutFile(): void {
		$place = $this->createPlace();
		$id = (string)$this->createPhoto($place)['id'];
		$upload = $this->request('PUT', '/photos/' . $id . '/content', self::png(), ['Content-Type: image/png']);
		$fileId = (int)$upload['data']['fileId'];

		Server::get(IRootFolder::class)->getUserFolder($this->userId)->getFirstNodeById($fileId)?->delete();

		$listed = $this->request('GET', '/places/' . $place . '/photos')['data'];
		$this->assertSame($id, $listed[0]['id']);
		$this->assertNull($listed[0]['fileId'], 'as in pulls');
	}

	public function testAnImportNeverLinksAPhotoToTheFileOfAnotherPhoto(): void {
		$place = $this->createPlace();
		$owner = (string)$this->createPhoto($place)['id'];
		$other = (string)$this->createPhoto($place)['id'];
		$fileId = (int)$this->request('PUT', '/photos/' . $owner . '/content', self::png(), ['Content-Type: image/png'])['data']['fileId'];
		$path = (string)Server::get(PhotoFiles::class)->relativePath($this->userId, $fileId);

		Server::get(PhotoFileLinker::class)->link($this->userId, [$other => $path, $owner => $path]);

		$files = array_column($this->request('GET', '/places/' . $place . '/photos')['data'], 'fileId', 'id');
		$this->assertSame([$owner => $fileId, $other => null], $files);
	}

	public function testCreateTakesAClientId(): void {
		$place = $this->createPlace();
		$id = Uuid::v7();

		$this->assertSame($id, $this->createPhoto($place, ['id' => $id])['id']);
		$this->assertSame(409, $this->request('POST', '/places/' . $place . '/photos', ['id' => $id])['status']);
	}

	public function testCreateRejectsAnotherPlaceInTheBody(): void {
		$place = $this->createPlace();
		$otherPlace = $this->createPlace();

		$this->assertSame($place, $this->createPhoto($place, ['placeId' => $place])['placeId']);
		$mismatch = $this->request('POST', '/places/' . $place . '/photos', ['placeId' => $otherPlace]);

		$this->assertSame(400, $mismatch['status']);
		$this->assertArrayHasKey('placeId', $mismatch['data']['errors']);
		$this->assertSame([], $this->listedIds($otherPlace));
	}

	public function testCreateRejectsInvalidFields(): void {
		$place = $this->createPlace();

		$response = $this->request('POST', '/places/' . $place . '/photos', ['attribution' => str_repeat('a', 513), 'sourceUrl' => 'ftp://example.org', 'fileId' => 5]);

		$this->assertSame(400, $response['status']);
		$this->assertEqualsCanonicalizing(['attribution', 'sourceUrl', 'fileId'], array_keys($response['data']['errors']));
	}

	public function testUpdateCaptionNeedsIfMatch(): void {
		$place = $this->createPlace();
		$photo = $this->createPhoto($place, ['caption' => 'Old']);
		$path = '/photos/' . $photo['id'];

		$this->assertSame(428, $this->request('PUT', $path, ['caption' => 'New'])['status']);

		$updated = $this->request('PUT', $path, ['caption' => 'New'], ['If-Match: "' . $photo['version'] . '"']);
		$this->assertSame(200, $updated['status']);
		$this->assertSame('New', $updated['data']['caption']);

		$stale = $this->request('PUT', $path, ['caption' => 'Mine'], ['If-Match: "' . $photo['version'] . '"']);
		$this->assertSame(412, $stale['status']);
		$this->assertSame('New', $stale['data']['caption']);
	}

	public function testUpdateKeepsThePlaceImmutable(): void {
		$photo = $this->createPhoto($this->createPlace());

		$response = $this->request('PUT', '/photos/' . $photo['id'], ['placeId' => $this->createPlace()], ['If-Match: ' . $photo['version']]);

		$this->assertSame(400, $response['status']);
		$this->assertArrayHasKey('placeId', $response['data']['errors']);
	}

	public function testDeleteRemovesFromList(): void {
		$place = $this->createPlace();
		$photo = (string)$this->createPhoto($place)['id'];

		$deleted = $this->request('DELETE', '/photos/' . $photo);

		$this->assertSame(200, $deleted['status']);
		$this->assertSame([], $this->listedIds($place));
		$this->assertSame(404, $this->request('DELETE', '/photos/' . $photo)['status']);
	}

	public function testForeignPlaceIs404(): void {
		$foreignPlace = $this->createPlace($this->otherUserId);
		$foreignPhoto = (string)$this->request('POST', '/places/' . $foreignPlace . '/photos', [], [], $this->otherUserId)['data']['id'];
		$deletedPlace = $this->createPlace();
		$this->request('DELETE', '/places/' . $deletedPlace);

		foreach ([$foreignPlace, $deletedPlace, Uuid::v7()] as $place) {
			$this->assertSame(404, $this->request('GET', '/places/' . $place . '/photos')['status'], $place);
			$this->assertSame(404, $this->request('POST', '/places/' . $place . '/photos', [])['status'], $place);
		}
		$this->assertSame(404, $this->request('PUT', '/photos/' . $foreignPhoto, ['caption' => 'x'], ['If-Match: 1'])['status']);
		$this->assertSame(404, $this->request('DELETE', '/photos/' . $foreignPhoto)['status']);
	}

	public function testAttributionRoundTripsThroughPull(): void {
		$place = $this->createPlace();
		$photo = $this->createPhoto($place, ['attribution' => 'Jane Doe', 'sourceUrl' => 'https://example.org/p']);

		$pulled = $this->request('GET', '/sync/pull?cursor=0')['data']['changes']['photos'];

		$this->assertSame($photo['id'], $pulled[0]['id']);
		$this->assertSame('Jane Doe', $pulled[0]['attribution']);
		$this->assertSame('https://example.org/p', $pulled[0]['sourceUrl']);
	}

	public function testPushWritesAttribution(): void {
		$place = $this->createPlace();
		$photoId = Uuid::v7();
		$mutation = ['mutationId' => 1, 'type' => 'photo', 'id' => $photoId, 'op' => 'upsert', 'baseVersion' => null, 'fields' => ['placeId' => $place, 'attribution' => 'Pushed']];

		$push = $this->request('POST', '/sync/push', ['clientId' => Uuid::v7(), 'mutations' => [$mutation]]);

		$this->assertSame(200, $push['status'], json_encode($push['data']));
		$this->assertSame('Pushed', $this->request('GET', '/places/' . $place . '/photos')['data'][0]['attribution']);
	}

	/** Only rejections: an accepted import would download from Wikimedia (CommonsImporterTest covers it). */
	public function testImportRejectsUrlsOutsideWikimedia(): void {
		$place = $this->createPlace();

		$response = $this->request('POST', '/places/' . $place . '/photos/import', [
			'fullUrl' => 'http://127.0.0.1/private.jpg',
			'pageUrl' => 'https://commons.wikimedia.org/wiki/File:Lake.jpg',
			'author' => 'Jane Doe',
			'license' => 'CC BY-SA 4.0',
		]);

		$this->assertSame(400, $response['status']);
		$this->assertArrayHasKey('fullUrl', $response['data']['errors']);
		$this->assertSame([], $this->listedIds($place));
	}

	public function testImportIntoAnotherUsersPlaceIsNotFound(): void {
		$place = $this->createPlace($this->otherUserId);

		$response = $this->request('POST', '/places/' . $place . '/photos/import', [
			'fullUrl' => 'https://upload.wikimedia.org/wikipedia/commons/a/a8/Lake.jpg',
			'pageUrl' => 'https://commons.wikimedia.org/wiki/File:Lake.jpg',
			'author' => 'Jane Doe',
			'license' => 'CC BY-SA 4.0',
		]);

		$this->assertSame(404, $response['status']);
	}
}
