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
		$fileC = $this->upload('day2-no-position.jpg');
		$this->request('POST', '/trips/' . $trip['id'] . '/photos', ['fileIds' => [$fileA, $fileB, $fileC]]);
		$details = $this->request('GET', '/trips/' . $trip['id'])['data'];
		$homePhoto = $details['photos'][0];
		$awayPhoto = $details['photos'][1];
		$hiddenPhoto = $details['photos'][2];
		$this->request('PUT', '/trip-photos/' . $hiddenPhoto['id'], ['hidden' => true], ['If-Match: "' . $hiddenPhoto['version'] . '"']);

		// Owner sets home at fileA's location so that home-near stop and photo are excluded from public shares.
		$this->request('PUT', '/settings', ['home' => ['lat' => $homePhoto['latitude'], 'lon' => $homePhoto['longitude'], 'label' => 'Home']]);

		// Initially unshared.
		$initial = $this->request('GET', '/trips/' . $trip['id'] . '/share');
		$this->assertSame(200, $initial['status']);
		$this->assertNull($initial['data']);
		$this->assertSame(404, $this->request('GET', '/trips/' . $trip['id'] . '/share', null, [], $this->otherUserId)['status']);

		// Create share without explicit options: notes default to false while map/figures/days/photos default to true.
		$created = $this->request('POST', '/trips/' . $trip['id'] . '/share');
		$this->assertSame(200, $created['status'], json_encode($created['data']));
		$token = (string)$created['data']['token'];
		$this->assertSame(32, strlen($token));
		$this->assertFalse($created['data']['showNotes']);
		$this->assertTrue($created['data']['showMap']);
		$this->assertTrue($created['data']['showPhotos']);
		$this->assertStringContainsString('/s/' . $token, (string)$created['data']['url']);

		// Public page works unauthenticated, hides notes by default, omits the home-near stop/photo, sets Referrer-Policy, and emits Open Graph metadata.
		$page = $this->anonymous('/apps/tripbook/s/' . $token, ['Accept: text/html']);
		$this->assertSame(200, $page['status']);
		$this->assertSame('no-referrer', $page['headers']['referrer-policy'] ?? null);
		$this->assertStringContainsString('tripbook-public', $page['body']);
		$this->assertStringContainsString('og:title', $page['body']);
		$this->assertStringContainsString('Iceland', $page['body']);
		$this->assertStringNotContainsString('Diary note', $page['body']);
		$this->assertStringNotContainsString((string)$homePhoto['id'], $page['body']);
		$this->assertStringContainsString((string)$awayPhoto['id'], $page['body']);

		// Public route returns empty (only one non-home located stop remains).
		$route = $this->anonymous('/apps/tripbook/s/' . $token . '/route', ['Accept: application/json']);
		$this->assertSame(200, $route['status']);
		$this->assertSame(['distanceM' => 0, 'segments' => [], 'legs' => []], json_decode($route['body'], true));

		// Public GPX includes the away stop waypoint and never leaks the home-near stop.
		$gpx = $this->anonymous('/apps/tripbook/s/' . $token . '/gpx');
		$this->assertSame(200, $gpx['status']);
		$this->assertStringContainsString('<gpx', $gpx['body']);
		$this->assertSame(1, substr_count($gpx['body'], '<wpt'));

		// Owner GPX download works and returns both located stops.
		$ownerGpx = $this->binary('/trips/' . $trip['id'] . '/gpx');
		$this->assertSame(200, $ownerGpx['status']);
		$this->assertSame(2, substr_count($ownerGpx['body'], '<wpt'));
		$this->assertSame(404, $this->binary('/trips/' . $trip['id'] . '/gpx', $this->otherUserId)['status']);

		// Public photo preview works for the away photo, returns 404 for both home-near and hidden photos.
		$okPreview = $this->anonymous('/apps/tripbook/s/' . $token . '/photos/' . $awayPhoto['id'] . '/preview?x=64&y=64');
		$this->assertSame(200, $okPreview['status']);
		$this->assertIsArray(getimagesizefromstring($okPreview['body']));
		$homePreview = $this->anonymous('/apps/tripbook/s/' . $token . '/photos/' . $homePhoto['id'] . '/preview?x=64&y=64');
		$this->assertSame(404, $homePreview['status']);
		$hiddenPreview = $this->anonymous('/apps/tripbook/s/' . $token . '/photos/' . $hiddenPhoto['id'] . '/preview?x=64&y=64');
		$this->assertSame(404, $hiddenPreview['status']);

		// Turning off photos blocks the preview endpoint immediately; turning off map blocks route.
		$updated = $this->request('PUT', '/trips/' . $trip['id'] . '/share', ['showPhotos' => false, 'showMap' => false]);
		$this->assertSame(200, $updated['status']);
		$this->assertSame(404, $this->anonymous('/apps/tripbook/s/' . $token . '/photos/' . $awayPhoto['id'] . '/preview?x=64&y=64')['status']);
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
