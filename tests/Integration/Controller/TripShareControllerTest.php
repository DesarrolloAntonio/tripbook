<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Integration\Controller;

use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Server;

final class TripShareControllerTest extends OcsHttpTestCase {
	protected function tearDown(): void {
		$root = Server::get(IRootFolder::class);
		foreach ([$this->userId, $this->otherUserId] as $uid) {
			$folder = $root->getUserFolder($uid);
			if ($folder->nodeExists('ShareTrip')) {
				$folder->get('ShareTrip')->delete();
			}
		}
		parent::tearDown();
	}

	private function folder(): Folder {
		$user = Server::get(IRootFolder::class)->getUserFolder($this->userId);
		return $user->nodeExists('ShareTrip') ? $user->get('ShareTrip') : $user->newFolder('ShareTrip');
	}

	private function upload(string $fixture): int {
		$content = (string)file_get_contents(__DIR__ . '/../../fixtures/trip/' . $fixture);
		return $this->folder()->newFile($fixture, $content)->getId();
	}

	public function testLifecyclePublicPagePreviewAndPrivacy(): void {
		$trip = $this->request('POST', '/trips', ['name' => 'Iceland', 'notes' => 'Diary note'])['data'];
		$fileA = $this->upload('day1-geotagged.jpg');
		$fileB = $this->upload('day2-geotagged.jpg');
		$this->request('POST', '/trips/' . $trip['id'] . '/photos', ['fileIds' => [$fileA, $fileB]]);
		$details = $this->request('GET', '/trips/' . $trip['id'])['data'];
		$visiblePhoto = $details['photos'][0];
		$hiddenPhoto = $details['photos'][1];
		$this->request('PUT', '/trip-photos/' . $hiddenPhoto['id'], ['hidden' => true], ['If-Match: "' . $hiddenPhoto['version'] . '"']);

		// Owner sets home near the visible photo so public responses strip its coordinates.
		$this->request('PUT', '/settings', ['home' => ['lat' => $visiblePhoto['latitude'], 'lon' => $visiblePhoto['longitude'], 'label' => 'Home']]);

		// Initially unshared.
		$initial = $this->request('GET', '/trips/' . $trip['id'] . '/share');
		$this->assertSame(200, $initial['status']);
		$this->assertNull($initial['data']);
		$this->assertSame(404, $this->request('GET', '/trips/' . $trip['id'] . '/share', null, [], $this->otherUserId)['status']);

		// Create share.
		$created = $this->request('POST', '/trips/' . $trip['id'] . '/share', ['showNotes' => false]);
		$this->assertSame(200, $created['status'], json_encode($created['data']));
		$token = (string)$created['data']['token'];
		$this->assertSame(32, strlen($token));
		$this->assertFalse($created['data']['showNotes']);
		$this->assertTrue($created['data']['showPhotos']);
		$this->assertStringContainsString('/s/' . $token, (string)$created['data']['url']);

		// Public page works unauthenticated, strips notes and home coordinates, and emits title + Open Graph metadata.
		$page = $this->anonymous('/apps/tripbook/s/' . $token, ['Accept: text/html']);
		$this->assertSame(200, $page['status']);
		$this->assertStringContainsString('tripbook-public', $page['body']);
		$this->assertStringContainsString('og:title', $page['body']);
		$this->assertStringContainsString('Iceland', $page['body']);
		$this->assertStringNotContainsString('Diary note', $page['body']);

		// Public route returns empty (the only visible stop was near home and stripped).
		$route = $this->anonymous('/apps/tripbook/s/' . $token . '/route', ['Accept: application/json']);
		$this->assertSame(200, $route['status']);
		$this->assertSame(['distanceM' => 0, 'segments' => [], 'legs' => []], json_decode($route['body'], true));

		// Public GPX works while map is enabled and omits stripped home coordinates.
		$gpx = $this->anonymous('/apps/tripbook/s/' . $token . '/gpx');
		$this->assertSame(200, $gpx['status']);
		$this->assertStringContainsString('<gpx', $gpx['body']);
		$this->assertStringNotContainsString('<wpt', $gpx['body']);

		// Owner GPX download works and returns valid XML.
		$ownerGpx = $this->binary('/trips/' . $trip['id'] . '/gpx');
		$this->assertSame(200, $ownerGpx['status']);
		$this->assertStringContainsString('<wpt', $ownerGpx['body']);
		$this->assertSame(404, $this->binary('/trips/' . $trip['id'] . '/gpx', $this->otherUserId)['status']);

		// Public photo preview works for visible photo, returns 404 for hidden photo.
		$okPreview = $this->anonymous('/apps/tripbook/s/' . $token . '/photos/' . $visiblePhoto['id'] . '/preview?x=64&y=64');
		$this->assertSame(200, $okPreview['status']);
		$this->assertIsArray(getimagesizefromstring($okPreview['body']));
		$hiddenPreview = $this->anonymous('/apps/tripbook/s/' . $token . '/photos/' . $hiddenPhoto['id'] . '/preview?x=64&y=64');
		$this->assertSame(404, $hiddenPreview['status']);

		// Turning off photos blocks the preview endpoint immediately; turning off map blocks route.
		$updated = $this->request('PUT', '/trips/' . $trip['id'] . '/share', ['showPhotos' => false, 'showMap' => false]);
		$this->assertSame(200, $updated['status']);
		$this->assertSame(404, $this->anonymous('/apps/tripbook/s/' . $token . '/photos/' . $visiblePhoto['id'] . '/preview?x=64&y=64')['status']);
		$this->assertSame(404, $this->anonymous('/apps/tripbook/s/' . $token . '/route', ['Accept: application/json'])['status']);
		$this->assertSame(404, $this->anonymous('/apps/tripbook/s/' . $token . '/gpx')['status']);

		// Regenerate token invalidates the old URL.
		$regen = $this->request('PUT', '/trips/' . $trip['id'] . '/share', ['regenerate' => true]);
		$this->assertSame(200, $regen['status']);
		$newToken = (string)$regen['data']['token'];
		$this->assertNotSame($token, $newToken);
		$this->assertSame(404, $this->anonymous('/apps/tripbook/s/' . $token, ['Accept: text/html'])['status']);
		$this->assertSame(200, $this->anonymous('/apps/tripbook/s/' . $newToken, ['Accept: text/html'])['status']);

		// Revoke share invalidates the new URL too.
		$revoked = $this->request('DELETE', '/trips/' . $trip['id'] . '/share');
		$this->assertSame(200, $revoked['status']);
		$this->assertNull($this->request('GET', '/trips/' . $trip['id'] . '/share')['data']);
		$this->assertSame(404, $this->anonymous('/apps/tripbook/s/' . $newToken, ['Accept: text/html'])['status']);
	}

	public function testDeletingATripRevokesItsPublicShare(): void {
		$trip = $this->request('POST', '/trips', ['name' => 'Cascade'])['data'];
		$token = (string)$this->request('POST', '/trips/' . $trip['id'] . '/share')['data']['token'];
		$this->assertSame(200, $this->anonymous('/apps/tripbook/s/' . $token, ['Accept: text/html'])['status']);

		$this->assertSame(200, $this->request('DELETE', '/trips/' . $trip['id'])['status']);
		$this->assertSame(404, $this->anonymous('/apps/tripbook/s/' . $token, ['Accept: text/html'])['status']);
	}
}
