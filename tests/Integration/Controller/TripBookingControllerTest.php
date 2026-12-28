<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Integration\Controller;

use OCP\Files\IRootFolder;
use OCP\Server;

final class TripBookingControllerTest extends OcsHttpTestCase {
	protected function tearDown(): void {
		$root = Server::get(IRootFolder::class);
		foreach ([$this->userId, $this->otherUserId] as $uid) {
			$folder = $root->getUserFolder($uid);
			if ($folder->nodeExists('BookingDocs')) {
				$folder->get('BookingDocs')->delete();
			}
		}
		parent::tearDown();
	}

	private function uploadDoc(string $userId, string $name, string $content = '%PDF-1.4 ticket'): int {
		$userFolder = Server::get(IRootFolder::class)->getUserFolder($userId);
		$dir = $userFolder->nodeExists('BookingDocs') ? $userFolder->get('BookingDocs') : $userFolder->newFolder('BookingDocs');
		return $dir->newFile($name, $content)->getId();
	}

	public function testBookingCrudAttachmentsMissingFileAndZeroCopyDelete(): void {
		$trip = $this->request('POST', '/trips', ['name' => 'Lisbon'])['data'];
		$tripId = (string)$trip['id'];

		$ticketId = $this->uploadDoc($this->userId, 'boarding-pass.pdf');
		$foreignFileId = $this->uploadDoc($this->otherUserId, 'secret.pdf');

		// Rejects attaching another user's file.
		$forbiddenFile = $this->request('POST', '/trips/' . $tripId . '/bookings', [
			'kind' => 'flight',
			'title' => 'Flight',
			'fileIds' => [$foreignFileId],
		]);
		$this->assertSame(400, $forbiddenFile['status']);

		// Creates booking with Nextcloud Files attachment.
		$created = $this->request('POST', '/trips/' . $tripId . '/bookings', [
			'kind' => 'flight',
			'title' => 'IB3162 MAD → LIS',
			'startDate' => '2026-08-12',
			'startTime' => '09:30',
			'endDate' => '2026-08-12',
			'endTime' => '10:45',
			'provider' => 'Iberia',
			'confirmationCode' => 'XYZ789',
			'fileIds' => [$ticketId],
		]);
		$this->assertSame(201, $created['status'], json_encode($created['data']));
		$bookingId = (string)$created['data']['id'];
		$this->assertCount(1, $created['data']['attachments']);
		$this->assertSame('boarding-pass.pdf', $created['data']['attachments'][0]['name']);
		$this->assertFalse($created['data']['attachments'][0]['missing']);

		// Other user cannot read or modify it.
		$this->assertSame(404, $this->request('GET', '/trips/' . $tripId . '/bookings', null, [], $this->otherUserId)['status']);

		// Updates booking fields while preserving attachment.
		$updated = $this->request('PUT', '/trips/' . $tripId . '/bookings/' . $bookingId, [
			'location' => 'Terminal 4',
		]);
		$this->assertSame(200, $updated['status']);
		$this->assertSame('Terminal 4', $updated['data']['location']);
		$this->assertCount(1, $updated['data']['attachments']);

		// Deleting the booking leaves the user's file intact in Nextcloud Files (zero-copy).
		$this->assertSame(200, $this->request('DELETE', '/trips/' . $tripId . '/bookings/' . $bookingId)['status']);
		$this->assertTrue(Server::get(IRootFolder::class)->getUserFolder($this->userId)->nodeExists('BookingDocs/boarding-pass.pdf'));

		// Re-create booking, then delete the file in Files: attachment reports missing=true gracefully.
		$recreated = $this->request('POST', '/trips/' . $tripId . '/bookings', [
			'kind' => 'lodging',
			'title' => 'Hotel Rossio',
			'fileIds' => [$ticketId],
		]);
		$this->assertSame(201, $recreated['status']);
		Server::get(IRootFolder::class)->getUserFolder($this->userId)->get('BookingDocs/boarding-pass.pdf')->delete();

		$listed = $this->request('GET', '/trips/' . $tripId . '/bookings');
		$this->assertSame(200, $listed['status']);
		$this->assertCount(1, $listed['data']);
		$this->assertTrue($listed['data'][0]['attachments'][0]['missing']);

		// Deleting the trip cascades and removes its bookings.
		$this->assertSame(200, $this->request('DELETE', '/trips/' . $tripId)['status']);
		$this->assertSame(404, $this->request('GET', '/trips/' . $tripId . '/bookings')['status']);
	}
}
