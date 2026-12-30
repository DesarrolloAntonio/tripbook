<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Integration\Controller;

use OCA\Tripbook\Sync\Uuid;
use OCP\Files\IRootFolder;
use OCP\Server;

final class TripBookingControllerTest extends OcsHttpTestCase {
	protected function tearDown(): void {
		$root = Server::get(IRootFolder::class);
		foreach ([$this->userId, $this->otherUserId] as $uid) {
			$folder = $root->getUserFolder($uid);
			foreach (['BookingDocs', 'Tripbook'] as $dir) {
				if ($folder->nodeExists($dir)) {
					$folder->get($dir)->delete();
				}
			}
		}
		parent::tearDown();
	}

	private function uploadDoc(string $userId, string $name, string $content = '%PDF-1.4 ticket'): int {
		$userFolder = Server::get(IRootFolder::class)->getUserFolder($userId);
		$dir = $userFolder->nodeExists('BookingDocs') ? $userFolder->get('BookingDocs') : $userFolder->newFolder('BookingDocs');
		return $dir->newFile($name, $content)->getId();
	}

	public function testBookingCrudAttachmentsDownloadUploadSyncAndPublicPrivacy(): void {
		$trip = $this->request('POST', '/trips', ['name' => 'Lisbon'])['data'];
		$tripId = (string)$trip['id'];

		$ticketBytes = "%PDF-1.4\nboarding-pass-content";
		$ticketId = $this->uploadDoc($this->userId, 'boarding-pass.pdf', $ticketBytes);
		$foreignFileId = $this->uploadDoc($this->otherUserId, 'secret.pdf');

		// Rejects attaching another user's file.
		$forbiddenFile = $this->request('POST', '/trips/' . $tripId . '/bookings', [
			'kind' => 'flight',
			'title' => 'Flight',
			'fileIds' => [$foreignFileId],
		]);
		$this->assertSame(400, $forbiddenFile['status']);

		// Creates booking with Nextcloud Files attachment, endLocation and Date Line -1 day.
		$created = $this->request('POST', '/trips/' . $tripId . '/bookings', [
			'kind' => 'flight',
			'title' => 'JL784 Tokyo → Honolulu',
			'startDate' => '2026-08-12',
			'startTime' => '21:30',
			'endDate' => '2026-08-11',
			'endTime' => '10:15',
			'location' => 'Tokyo (NRT)',
			'endLocation' => 'Honolulu (HNL)',
			'provider' => 'Japan Airlines',
			'confirmationCode' => 'SECRET-PNR-999',
			'fileIds' => [$ticketId],
		]);
		$this->assertSame(201, $created['status'], json_encode($created['data']));
		$bookingId = (string)$created['data']['id'];
		$this->assertSame('Honolulu (HNL)', $created['data']['endLocation']);
		$this->assertSame([$ticketId], $created['data']['fileIds']);
		$this->assertCount(1, $created['data']['attachments']);
		$this->assertSame('boarding-pass.pdf', $created['data']['attachments'][0]['name']);
		$this->assertSame(strlen($ticketBytes), $created['data']['attachments'][0]['size']);
		$this->assertNotEmpty($created['data']['attachments'][0]['etag']);
		$this->assertFalse($created['data']['attachments'][0]['missing']);
		$this->assertSame('"' . $created['data']['version'] . '"', $created['headers']['etag'] ?? null);

		// Attachment streaming download: 200 with security headers, then 304 on If-None-Match.
		$dl = $this->binary('/trips/' . $tripId . '/bookings/' . $bookingId . '/attachments/' . $ticketId);
		$this->assertSame(200, $dl['status']);
		$this->assertSame($ticketBytes, $dl['body']);
		$this->assertSame('nosniff', $dl['headers']['x-content-type-options'] ?? null);
		$this->assertStringContainsString('attachment;', $dl['headers']['content-disposition'] ?? '');
		$this->assertStringContainsString('boarding-pass.pdf', $dl['headers']['content-disposition'] ?? '');
		$this->assertSame((string)strlen($ticketBytes), $dl['headers']['content-length'] ?? null);
		$etag = $dl['headers']['etag'] ?? '';
		$this->assertNotSame('', $etag);

		$notModified = $this->binary('/trips/' . $tripId . '/bookings/' . $bookingId . '/attachments/' . $ticketId, null, ['If-None-Match: ' . $etag]);
		$this->assertSame(304, $notModified['status']);

		// Other user and unlinked fileIds receive 404 OCS JSON.
		$otherDl = $this->request('GET', '/trips/' . $tripId . '/bookings/' . $bookingId . '/attachments/' . $ticketId, null, [], $this->otherUserId);
		$this->assertSame(404, $otherDl['status']);
		$unlinkedDl = $this->request('GET', '/trips/' . $tripId . '/bookings/' . $bookingId . '/attachments/' . $foreignFileId);
		$this->assertSame(404, $unlinkedDl['status']);

		// Idempotent raw-body mobile attachment upload.
		$voucherBytes = "%PDF-1.4\nhotel-voucher-bytes";
		$up1 = $this->request(
			'PUT',
			'/trips/' . $tripId . '/bookings/' . $bookingId . '/attachments?name=voucher.pdf',
			$voucherBytes,
			['Content-Type: application/pdf'],
		);
		$this->assertSame(200, $up1['status'], json_encode($up1['data']));
		$this->assertCount(2, $up1['data']['attachments']);
		$uploadedFileId = $up1['data']['fileIds'][1];

		// Repeating the exact same upload does not duplicate the file or bump version.
		$up2 = $this->request(
			'PUT',
			'/trips/' . $tripId . '/bookings/' . $bookingId . '/attachments?name=voucher.pdf',
			$voucherBytes,
			['Content-Type: application/pdf'],
		);
		$this->assertSame(200, $up2['status'], json_encode($up2['data']));
		$this->assertSame($up1['data']['fileIds'], $up2['data']['fileIds']);
		$this->assertSame($up1['data']['version'], $up2['data']['version']);
		$this->assertSame($uploadedFileId, $up2['data']['fileIds'][1]);

		// PUT updates position and location while preserving attachments.
		$updated = $this->request('PUT', '/trips/' . $tripId . '/bookings/' . $bookingId, [
			'location' => 'Terminal 2',
			'position' => 7,
		]);
		$this->assertSame(200, $updated['status']);
		$this->assertSame('Terminal 2', $updated['data']['location']);
		$this->assertSame(7, $updated['data']['position']);
		$this->assertCount(2, $updated['data']['attachments']);

		// Public trip link NEVER leaks bookings, confirmation codes, attachment filenames, or checklists.
		$this->request('POST', '/trips/' . $tripId . '/checklist', ['label' => 'PRIVATE-CHECKLIST-ITEM']);
		$share = $this->request('POST', '/trips/' . $tripId . '/share')['data'];
		$publicPage = $this->anonymous('/apps/tripbook/s/' . $share['token'], ['Accept: text/html']);
		$this->assertSame(200, $publicPage['status']);
		$this->assertStringNotContainsString('SECRET-PNR-999', $publicPage['body']);
		$this->assertStringNotContainsString('JL784', $publicPage['body']);
		$this->assertStringNotContainsString('boarding-pass.pdf', $publicPage['body']);
		$this->assertStringNotContainsString('PRIVATE-CHECKLIST-ITEM', $publicPage['body']);

		// Sync pull includes booking with hydrated attachments.
		$pull = $this->request('GET', '/sync/pull?cursor=0')['data'];
		$this->assertCount(1, $pull['changes']['bookings']);
		$this->assertSame($bookingId, $pull['changes']['bookings'][0]['id']);
		$this->assertCount(2, $pull['changes']['bookings'][0]['attachments']);

		// Sync push: coupled conflict on startDate/startTime/endDate/endTime & foreign fileId validation rejection.
		$clientId = Uuid::v7();
		$staleVersion = (int)$created['data']['version'];
		$serverEdit = $this->request('PUT', '/trips/' . $tripId . '/bookings/' . $bookingId, ['startTime' => '22:00'])['data'];
		$pushConflict = $this->request('POST', '/sync/push', [
			'clientId' => $clientId,
			'mutations' => [
				[
					'mutationId' => 1,
					'type' => 'booking',
					'id' => $bookingId,
					'op' => 'upsert',
					'baseVersion' => $staleVersion,
					'fields' => [
						'startDate' => '2026-08-12',
						'startTime' => '21:45',
						'endDate' => '2026-08-12',
						'endTime' => '10:30',
						'notes' => 'Non-conflicting note',
					],
				],
				[
					'mutationId' => 2,
					'type' => 'booking',
					'id' => $bookingId,
					'op' => 'upsert',
					'baseVersion' => $serverEdit['version'] + 1,
					'fields' => ['fileIds' => [$foreignFileId]],
				],
			],
		]);
		$this->assertSame(200, $pushConflict['status'], json_encode($pushConflict['data']));
		$res0 = $pushConflict['data']['results'][0];
		$this->assertSame('conflict', $res0['status']);
		$this->assertSame(['startDate', 'startTime', 'endDate', 'endTime'], $res0['conflictFields']);
		$this->assertSame('Non-conflicting note', $res0['server']['notes']);
		$this->assertSame('22:00', $res0['server']['startTime']);
		$this->assertCount(2, $res0['server']['attachments']);

		$res1 = $pushConflict['data']['results'][1];
		$this->assertSame('rejected', $res1['status']);
		$this->assertSame('validation', $res1['reason']);
		$this->assertArrayHasKey('fileIds', $res1['server']['errors']);

		// Deleting the booking leaves the user's file intact in Nextcloud Files (zero-copy).
		$deleted = $this->request('DELETE', '/trips/' . $tripId . '/bookings/' . $bookingId);
		$this->assertSame(200, $deleted['status']);
		$this->assertIsInt($deleted['data']['version']);
		$this->assertTrue(Server::get(IRootFolder::class)->getUserFolder($this->userId)->nodeExists('BookingDocs/boarding-pass.pdf'));

		// Re-create booking, then delete the file in Files: attachment reports missing=true gracefully,
		// and editing another field while keeping the missing fileId in fileIds still succeeds.
		$recreated = $this->request('POST', '/trips/' . $tripId . '/bookings', [
			'kind' => 'lodging',
			'title' => 'Hotel Rossio',
			'fileIds' => [$ticketId],
		]);
		$this->assertSame(201, $recreated['status']);
		$recreatedId = (string)$recreated['data']['id'];
		Server::get(IRootFolder::class)->getUserFolder($this->userId)->get('BookingDocs/boarding-pass.pdf')->delete();

		$listed = $this->request('GET', '/trips/' . $tripId . '/bookings');
		$this->assertSame(200, $listed['status']);
		$this->assertCount(1, $listed['data']);
		$this->assertTrue($listed['data'][0]['attachments'][0]['missing']);
		$this->assertNull($listed['data'][0]['attachments'][0]['size']);
		$this->assertNull($listed['data'][0]['attachments'][0]['etag']);

		$editMissing = $this->request('PUT', '/trips/' . $tripId . '/bookings/' . $recreatedId, [
			'notes' => 'Still editable',
			'fileIds' => [$ticketId],
		]);
		$this->assertSame(200, $editMissing['status'], json_encode($editMissing['data']));

		// Deleting the trip cascades and tombstones its live bookings in `/sync/pull`.
		$cursorBeforeTripDelete = (int)$this->request('GET', '/sync/pull?cursor=0')['data']['cursor'];
		$this->assertSame(200, $this->request('DELETE', '/trips/' . $tripId)['status']);
		$this->assertSame(404, $this->request('GET', '/trips/' . $tripId . '/bookings')['status']);

		$pullAfterTripDelete = $this->request('GET', '/sync/pull?cursor=' . $cursorBeforeTripDelete)['data'];
		$this->assertSame([$recreatedId], $pullAfterTripDelete['deleted']['bookings']);
	}

	public function testExportsTripBookingsAndDatedStopsAsIcs(): void {
		$trip = $this->request('POST', '/trips', [
			'name' => 'Lisbon Getaway',
			'startDate' => '2026-08-12',
			'endDate' => '2026-08-15',
		])['data'];
		$tripId = (string)$trip['id'];

		$booking = $this->request('POST', '/trips/' . $tripId . '/bookings', [
			'kind' => 'flight',
			'title' => 'IB3162',
			'startDate' => '2026-08-12',
			'startTime' => '09:30',
			'endDate' => '2026-08-12',
			'endTime' => '10:45',
			'location' => 'Madrid (MAD)',
			'endLocation' => 'Lisbon (LIS)',
			'provider' => 'Iberia',
			'confirmationCode' => 'XYZ-999',
			'notes' => 'Window seat',
		])['data'];
		$bookingId = (string)$booking['id'];

		$stop = $this->request('POST', '/trips/' . $tripId . '/stops', [
			'name' => 'Castelo de São Jorge',
			'date' => '2026-08-13',
			'latitude' => 38.7139,
			'longitude' => -9.1394,
			'note' => 'Arrive early',
		])['data'];
		$stopId = (string)$stop['stop']['id'];

		$ics = $this->binary('/trips/' . $tripId . '/ics');
		$this->assertSame(200, $ics['status']);
		$this->assertStringContainsString('text/calendar', $ics['headers']['content-type'] ?? '');
		$this->assertStringContainsString('attachment;', $ics['headers']['content-disposition'] ?? '');
		$this->assertStringContainsString('lisbon-getaway.ics', $ics['headers']['content-disposition'] ?? '');

		$unfolded = str_replace("\r\n ", '', $ics['body']);
		$this->assertStringContainsString("BEGIN:VCALENDAR\r\n", $unfolded);
		$this->assertStringContainsString('UID:trip-' . $tripId . '@tripbook', $unfolded);
		$this->assertStringContainsString('UID:booking-' . $bookingId . '@tripbook', $unfolded);
		$this->assertStringContainsString('UID:stop-' . $stopId . '@tripbook', $unfolded);
		$this->assertStringContainsString('LOCATION:Madrid (MAD) -> Lisbon (LIS)', $unfolded);
		$this->assertStringContainsString('Confirmation: XYZ-999', $unfolded);
		$this->assertStringContainsString('GEO:38.713900;-9.139400', $unfolded);

		// Another user cannot download this private calendar.
		$this->assertSame(404, $this->binary('/trips/' . $tripId . '/ics', $this->otherUserId)['status']);
	}
}
