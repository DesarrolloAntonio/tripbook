<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Integration\Controller;

use OCP\Files\IRootFolder;
use OCP\Server;

final class TripAlbumSyncControllerTest extends OcsHttpTestCase {
	/** Minimal valid 1x1 PNG image. */
	private const string PNG_BASE64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

	protected function tearDown(): void {
		$root = Server::get(IRootFolder::class);
		foreach ([$this->userId, $this->otherUserId] as $uid) {
			$folder = $root->getUserFolder($uid);
			foreach (['SyncedTrips', 'Tripbook'] as $dir) {
				if ($folder->nodeExists($dir)) {
					$folder->get($dir)->delete();
				}
			}
		}
		parent::tearDown();
	}

	private function pngBytes(string $extra = ''): string {
		$bytes = base64_decode(self::PNG_BASE64, true);
		$this->assertIsString($bytes);
		return $bytes . $extra;
	}

	public function testSourceManagementPhotoFilesListAndBidirectionalFolderSync(): void {
		$trip = $this->request('POST', '/trips', ['name' => 'Dolomites'])['data'];
		$tripId = (string)$trip['id'];

		// Upload a photo before linking any folder: lands in Tripbook/trips/<tripId>/.
		$uploaded = $this->request(
			'PUT',
			'/trips/' . $tripId . '/photos/upload?name=lunch.png',
			$this->pngBytes(),
			['Content-Type: image/png'],
		);
		$this->assertSame(201, $uploaded['status'], json_encode($uploaded['data']));
		$uploadedFileId = (int)$uploaded['data']['fileId'];

		// listPhotoFiles returns the relative path and synced flag for WebDAV album sync.
		$files = $this->request('GET', '/trips/' . $tripId . '/photos/files');
		$this->assertSame(200, $files['status']);
		$this->assertCount(1, $files['data']);
		$this->assertSame($uploadedFileId, $files['data'][0]['fileId']);
		$this->assertSame('Tripbook/trips/' . $tripId . '/lunch.png', $files['data'][0]['path']);
		$this->assertFalse($files['data'][0]['synced']);

		// PUT/DELETE /trips/{id}/source updates and clears source cleanly; mark-synced tracks album confirmation.
		$linkedAlbum = $this->request('PUT', '/trips/' . $tripId . '/source', [
			'kind' => 'album',
			'ref' => 'Dolomites 2026',
		]);
		$this->assertSame(200, $linkedAlbum['status'], json_encode($linkedAlbum['data']));
		$this->assertEquals(['kind' => 'album', 'ref' => 'Dolomites 2026'], $linkedAlbum['data']['source']);

		$marked = $this->request('POST', '/trips/' . $tripId . '/photos/mark-synced', [
			'album' => 'Dolomites 2026',
			'fileIds' => [$uploadedFileId],
		]);
		$this->assertSame(200, $marked['status'], json_encode($marked['data']));
		$this->assertSame(1, $marked['data']['marked']);

		$filesAfterMark = $this->request('GET', '/trips/' . $tripId . '/photos/files');
		$this->assertTrue($filesAfterMark['data'][0]['synced']);

		// Clearing/switching source resets synced tracking so a new album starts fresh.
		$cleared = $this->request('DELETE', '/trips/' . $tripId . '/source');
		$this->assertSame(200, $cleared['status']);
		$this->assertNull($cleared['data']['source']);
		$filesAfterClear = $this->request('GET', '/trips/' . $tripId . '/photos/files');
		$this->assertFalse($filesAfterClear['data'][0]['synced']);

		// Create a Files folder with one pre-existing image, then sync the trip to that folder:
		// 1) Moves Tripbook-uploaded `lunch.png` into `SyncedTrips/Dolomites` preserving its fileId.
		// 2) Pulls `mountain.png` from that folder into the trip.
		$userFolder = Server::get(IRootFolder::class)->getUserFolder($this->userId);
		$targetFolder = $userFolder->newFolder('SyncedTrips')->newFolder('Dolomites');
		$mountainId = $targetFolder->newFile('mountain.png', $this->pngBytes('m'))->getId();

		$synced = $this->request('POST', '/trips/' . $tripId . '/sync-folder', [
			'createFolderPath' => 'SyncedTrips/Dolomites',
		]);
		$this->assertSame(200, $synced['status'], json_encode($synced['data']));
		$this->assertSame($targetFolder->getId(), $synced['data']['folderId']);
		$this->assertSame(1, $synced['data']['moved']);
		$this->assertSame(1, $synced['data']['pulled']);
		$this->assertEquals(['kind' => 'folder', 'ref' => (string)$targetFolder->getId()], $synced['data']['trip']['source']);
		$this->assertTrue($userFolder->nodeExists('SyncedTrips/Dolomites/lunch.png'));

		// Subsequent direct upload goes straight into the linked folder!
		$up2 = $this->request(
			'PUT',
			'/trips/' . $tripId . '/photos/upload?name=sunset.png',
			$this->pngBytes('s'),
			['Content-Type: image/png'],
		);
		$this->assertSame(201, $up2['status'], json_encode($up2['data']));
		$this->assertTrue($userFolder->nodeExists('SyncedTrips/Dolomites/sunset.png'));

		// All 3 visible photos (lunch, mountain, sunset) now report paths under SyncedTrips/Dolomites.
		$afterFiles = $this->request('GET', '/trips/' . $tripId . '/photos/files')['data'];
		$this->assertCount(3, $afterFiles);
		$returnedFileIds = array_column($afterFiles, 'fileId');
		$this->assertContains($uploadedFileId, $returnedFileIds);
		$this->assertContains($mountainId, $returnedFileIds);
		foreach ($afterFiles as $entry) {
			$this->assertStringStartsWith('SyncedTrips/Dolomites/', $entry['path']);
		}
	}
}
