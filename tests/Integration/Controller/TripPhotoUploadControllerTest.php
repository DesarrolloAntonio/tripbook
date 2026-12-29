<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Integration\Controller;

use OCP\Files\IRootFolder;
use OCP\Server;

final class TripPhotoUploadControllerTest extends OcsHttpTestCase {
	/** Minimal valid 1x1 PNG image. */
	private const string PNG_BASE64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

	protected function tearDown(): void {
		$root = Server::get(IRootFolder::class);
		foreach ([$this->userId, $this->otherUserId] as $uid) {
			$folder = $root->getUserFolder($uid);
			foreach (['StopPhotos', 'Tripbook'] as $dir) {
				if ($folder->nodeExists($dir)) {
					$folder->get($dir)->delete();
				}
			}
		}
		parent::tearDown();
	}

	private function pngBytes(): string {
		$bytes = base64_decode(self::PNG_BASE64, true);
		$this->assertIsString($bytes);
		return $bytes;
	}

	private function saveUserImage(string $userId, string $name): int {
		$userFolder = Server::get(IRootFolder::class)->getUserFolder($userId);
		$dir = $userFolder->nodeExists('StopPhotos') ? $userFolder->get('StopPhotos') : $userFolder->newFolder('StopPhotos');
		return $dir->newFile($name, $this->pngBytes())->getId();
	}

	public function testImportFilesIntoStopAndDirectPhotoUpload(): void {
		$trip = $this->request('POST', '/trips', ['name' => 'Rome Food Tour'])['data'];
		$tripId = (string)$trip['id'];
		$otherTrip = $this->request('POST', '/trips', ['name' => 'Other Trip'])['data'];
		$otherTripId = (string)$otherTrip['id'];

		$stop = $this->request('POST', '/trips/' . $tripId . '/stops', ['name' => 'Trattoria Da Enzo', 'date' => '2026-09-01'])['data']['stop'];
		$stopId = (string)$stop['id'];
		$otherStop = $this->request('POST', '/trips/' . $otherTripId . '/stops', ['name' => 'Other Stop'])['data']['stop'];
		$otherStopId = (string)$otherStop['id'];

		$fileId = $this->saveUserImage($this->userId, 'carbonara.png');

		// Rejects stopId belonging to a different trip.
		$badStop = $this->request('POST', '/trips/' . $tripId . '/photos', [
			'fileIds' => [$fileId],
			'stopId' => $otherStopId,
		]);
		$this->assertSame(400, $badStop['status']);

		// Imports fileIds directly into the chosen stop.
		$imported = $this->request('POST', '/trips/' . $tripId . '/photos', [
			'fileIds' => [$fileId],
			'stopId' => $stopId,
		]);
		$this->assertSame(200, $imported['status'], json_encode($imported['data']));
		$this->assertSame(1, $imported['data']['added']);

		$details = $this->request('GET', '/trips/' . $tripId)['data'];
		$this->assertCount(1, $details['photos']);
		$this->assertSame($stopId, $details['photos'][0]['stopId']);

		// Direct upload: rejects non-image bytes with 415.
		$nonImage = $this->request(
			'PUT',
			'/trips/' . $tripId . '/photos/upload?name=not-image.txt&stopId=' . rawurlencode($stopId),
			'plain text',
			['Content-Type: text/plain'],
		);
		$this->assertSame(415, $nonImage['status']);

		// Direct upload: rejects stopId from another trip with 400.
		$wrongStopUpload = $this->request(
			'PUT',
			'/trips/' . $tripId . '/photos/upload?name=tiramisu.png&stopId=' . rawurlencode($otherStopId),
			$this->pngBytes(),
			['Content-Type: image/png'],
		);
		$this->assertSame(400, $wrongStopUpload['status']);

		// Direct upload: stores under <photo_folder>/trips/<tripId>/ and assigns straight to stopId.
		$up1 = $this->request(
			'PUT',
			'/trips/' . $tripId . '/photos/upload?name=tiramisu.png&stopId=' . rawurlencode($stopId),
			$this->pngBytes(),
			['Content-Type: image/png'],
		);
		$this->assertSame(201, $up1['status'], json_encode($up1['data']));
		$this->assertSame($stopId, $up1['data']['stopId']);
		$this->assertIsInt($up1['data']['fileId']);
		$this->assertSame('"' . $up1['data']['version'] . '"', $up1['headers']['etag'] ?? null);
		$this->assertTrue(Server::get(IRootFolder::class)->getUserFolder($this->userId)->nodeExists('Tripbook/trips/' . $tripId . '/tiramisu.png'));

		// Repeating the exact same upload is idempotent (same photo id and fileId).
		$up2 = $this->request(
			'PUT',
			'/trips/' . $tripId . '/photos/upload?name=tiramisu.png&stopId=' . rawurlencode($stopId),
			$this->pngBytes(),
			['Content-Type: image/png'],
		);
		$this->assertSame(201, $up2['status'], json_encode($up2['data']));
		$this->assertSame($up1['data']['id'], $up2['data']['id']);
		$this->assertSame($up1['data']['fileId'], $up2['data']['fileId']);

		// Another user cannot upload to this trip.
		$foreign = $this->request(
			'PUT',
			'/trips/' . $tripId . '/photos/upload?name=hack.png',
			$this->pngBytes(),
			['Content-Type: image/png'],
			$this->otherUserId,
		);
		$this->assertSame(404, $foreign['status']);
	}
}
