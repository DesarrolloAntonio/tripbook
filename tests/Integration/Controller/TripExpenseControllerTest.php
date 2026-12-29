<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Integration\Controller;

use OCA\Tripbook\Sync\Uuid;
use OCP\Files\IRootFolder;
use OCP\Server;

final class TripExpenseControllerTest extends OcsHttpTestCase {
	protected function tearDown(): void {
		$root = Server::get(IRootFolder::class);
		foreach ([$this->userId, $this->otherUserId] as $uid) {
			$folder = $root->getUserFolder($uid);
			foreach (['ReceiptDocs', 'Tripbook'] as $dir) {
				if ($folder->nodeExists($dir)) {
					$folder->get($dir)->delete();
				}
			}
		}
		parent::tearDown();
	}

	private function uploadReceipt(string $userId, string $name, string $content = '%PDF-1.4 receipt'): int {
		$userFolder = Server::get(IRootFolder::class)->getUserFolder($userId);
		$dir = $userFolder->nodeExists('ReceiptDocs') ? $userFolder->get('ReceiptDocs') : $userFolder->newFolder('ReceiptDocs');
		return $dir->newFile($name, $content)->getId();
	}

	public function testExpenseBudgetAttachmentsDownloadUploadSyncCascadesAndPublicPrivacy(): void {
		$trip = $this->request('POST', '/trips', ['name' => 'Swiss Alps'])['data'];
		$tripId = (string)$trip['id'];
		$otherTrip = $this->request('POST', '/trips', ['name' => 'Other Trip'])['data'];
		$otherTripId = (string)$otherTrip['id'];

		// Trip budget: rejects amount without currency, accepts valid budget pair.
		$badBudget = $this->request('PUT', '/trips/' . $tripId, ['budgetAmount' => 1200], ['If-Match: "' . $trip['version'] . '"']);
		$this->assertSame(400, $badBudget['status']);

		$budgetSet = $this->request('PUT', '/trips/' . $tripId, [
			'budgetAmount' => 1250.5,
			'budgetCurrency' => 'eur',
		], ['If-Match: "' . $trip['version'] . '"']);
		$this->assertSame(200, $budgetSet['status'], json_encode($budgetSet['data']));
		$this->assertSame(1250.5, $budgetSet['data']['budgetAmount']);
		$this->assertSame('EUR', $budgetSet['data']['budgetCurrency']);

		$booking = $this->request('POST', '/trips/' . $tripId . '/bookings', ['kind' => 'lodging', 'title' => 'Hotel Zermatt'])['data'];
		$bookingId = (string)$booking['id'];
		$otherBooking = $this->request('POST', '/trips/' . $otherTripId . '/bookings', ['kind' => 'lodging', 'title' => 'Other Hotel'])['data'];
		$otherBookingId = (string)$otherBooking['id'];

		$receiptBytes = "%PDF-1.4\ndinner-receipt-content";
		$receiptId = $this->uploadReceipt($this->userId, 'dinner-receipt.pdf', $receiptBytes);
		$foreignFileId = $this->uploadReceipt($this->otherUserId, 'secret-receipt.pdf');

		// Rejects attaching another user's file or linking a booking from another trip.
		$forbiddenFile = $this->request('POST', '/trips/' . $tripId . '/expenses', [
			'category' => 'food',
			'title' => 'Dinner',
			'amount' => 45.5,
			'currency' => 'EUR',
			'fileIds' => [$foreignFileId],
		]);
		$this->assertSame(400, $forbiddenFile['status']);

		$wrongBooking = $this->request('POST', '/trips/' . $tripId . '/expenses', [
			'category' => 'lodging',
			'title' => 'Hotel bill',
			'amount' => 240,
			'currency' => 'EUR',
			'bookingId' => $otherBookingId,
		]);
		$this->assertSame(400, $wrongBooking['status']);

		// Creates expense with receipt attachment and linked booking.
		$created = $this->request('POST', '/trips/' . $tripId . '/expenses', [
			'category' => 'food',
			'title' => 'PRIVATE-EXPENSE-DINNER',
			'amount' => 84.25,
			'currency' => 'eur',
			'date' => '2026-08-12',
			'notes' => 'Cheese fondue',
			'bookingId' => $bookingId,
			'fileIds' => [$receiptId],
		]);
		$this->assertSame(201, $created['status'], json_encode($created['data']));
		$expenseId = (string)$created['data']['id'];
		$this->assertSame(84.25, $created['data']['amount']);
		$this->assertSame('EUR', $created['data']['currency']);
		$this->assertSame($bookingId, $created['data']['bookingId']);
		$this->assertSame([$receiptId], $created['data']['fileIds']);
		$this->assertCount(1, $created['data']['attachments']);
		$this->assertSame('dinner-receipt.pdf', $created['data']['attachments'][0]['name']);
		$this->assertSame(strlen($receiptBytes), $created['data']['attachments'][0]['size']);
		$this->assertNotEmpty($created['data']['attachments'][0]['etag']);
		$this->assertFalse($created['data']['attachments'][0]['missing']);
		$this->assertSame('"' . $created['data']['version'] . '"', $created['headers']['etag'] ?? null);

		// Receipt streaming download: 200 with security headers, then 304 on If-None-Match.
		$dl = $this->binary('/trips/' . $tripId . '/expenses/' . $expenseId . '/attachments/' . $receiptId);
		$this->assertSame(200, $dl['status']);
		$this->assertSame($receiptBytes, $dl['body']);
		$this->assertSame('nosniff', $dl['headers']['x-content-type-options'] ?? null);
		$this->assertStringContainsString('attachment;', $dl['headers']['content-disposition'] ?? '');
		$this->assertStringContainsString('dinner-receipt.pdf', $dl['headers']['content-disposition'] ?? '');
		$this->assertSame((string)strlen($receiptBytes), $dl['headers']['content-length'] ?? null);
		$etag = $dl['headers']['etag'] ?? '';
		$this->assertNotSame('', $etag);

		$notModified = $this->binary('/trips/' . $tripId . '/expenses/' . $expenseId . '/attachments/' . $receiptId, null, ['If-None-Match: ' . $etag]);
		$this->assertSame(304, $notModified['status']);

		// Other user and unlinked fileIds receive 404 OCS JSON.
		$otherDl = $this->request('GET', '/trips/' . $tripId . '/expenses/' . $expenseId . '/attachments/' . $receiptId, null, [], $this->otherUserId);
		$this->assertSame(404, $otherDl['status']);
		$unlinkedDl = $this->request('GET', '/trips/' . $tripId . '/expenses/' . $expenseId . '/attachments/' . $foreignFileId);
		$this->assertSame(404, $unlinkedDl['status']);

		// Idempotent raw-body receipt upload.
		$ticketBytes = "%PDF-1.4\ntrain-ticket-bytes";
		$up1 = $this->request(
			'PUT',
			'/trips/' . $tripId . '/expenses/' . $expenseId . '/attachments?name=train-receipt.pdf',
			$ticketBytes,
			['Content-Type: application/pdf'],
		);
		$this->assertSame(200, $up1['status'], json_encode($up1['data']));
		$this->assertCount(2, $up1['data']['attachments']);
		$uploadedFileId = $up1['data']['fileIds'][1];

		$up2 = $this->request(
			'PUT',
			'/trips/' . $tripId . '/expenses/' . $expenseId . '/attachments?name=train-receipt.pdf',
			$ticketBytes,
			['Content-Type: application/pdf'],
		);
		$this->assertSame(200, $up2['status'], json_encode($up2['data']));
		$this->assertSame($up1['data']['fileIds'], $up2['data']['fileIds']);
		$this->assertSame($up1['data']['version'], $up2['data']['version']);
		$this->assertSame($uploadedFileId, $up2['data']['fileIds'][1]);

		// PUT updates fields while preserving attachments.
		$updated = $this->request('PUT', '/trips/' . $tripId . '/expenses/' . $expenseId, [
			'amount' => 92.5,
			'position' => 3,
		]);
		$this->assertSame(200, $updated['status']);
		$this->assertSame(92.5, $updated['data']['amount']);
		$this->assertSame(3, $updated['data']['position']);
		$this->assertCount(2, $updated['data']['attachments']);

		// Public trip link NEVER leaks trip budget or expenses.
		$share = $this->request('POST', '/trips/' . $tripId . '/share')['data'];
		$publicPage = $this->anonymous('/apps/tripbook/s/' . $share['token'], ['Accept: text/html']);
		$this->assertSame(200, $publicPage['status']);
		$this->assertStringNotContainsString('PRIVATE-EXPENSE-DINNER', $publicPage['body']);
		$this->assertStringNotContainsString('dinner-receipt.pdf', $publicPage['body']);
		$this->assertStringNotContainsString('budgetAmount', $publicPage['body']);
		$this->assertStringNotContainsString('1250.5', $publicPage['body']);

		// Sync pull includes expense with hydrated attachments and trip budget fields.
		$pull = $this->request('GET', '/sync/pull?cursor=0')['data'];
		$this->assertCount(1, $pull['changes']['expenses']);
		$this->assertSame($expenseId, $pull['changes']['expenses'][0]['id']);
		$this->assertCount(2, $pull['changes']['expenses'][0]['attachments']);
		$pulledTrips = array_values(array_filter($pull['changes']['trips'], static fn (array $t): bool => $t['id'] === $tripId));
		$this->assertSame(1250.5, $pulledTrips[0]['budgetAmount']);
		$this->assertSame('EUR', $pulledTrips[0]['budgetCurrency']);

		// Sync push: coupled conflict on amount/currency on expense, coupled conflict on budgetAmount/budgetCurrency on trip,
		// and foreign fileId rejection.
		$clientId = Uuid::v7();
		$staleExpenseVersion = (int)$created['data']['version'];
		$staleTripVersion = (int)$trip['version'];
		$pushConflict = $this->request('POST', '/sync/push', [
			'clientId' => $clientId,
			'mutations' => [
				[
					'mutationId' => 1,
					'type' => 'expense',
					'id' => $expenseId,
					'op' => 'upsert',
					'baseVersion' => $staleExpenseVersion,
					'fields' => [
						'amount' => 95.0,
						'currency' => 'USD',
						'notes' => 'Updated offline note',
					],
				],
				[
					'mutationId' => 2,
					'type' => 'trip',
					'id' => $tripId,
					'op' => 'upsert',
					'baseVersion' => $staleTripVersion,
					'fields' => [
						'budgetAmount' => 900.0,
						'budgetCurrency' => 'CHF',
					],
				],
				[
					'mutationId' => 3,
					'type' => 'expense',
					'id' => $expenseId,
					'op' => 'upsert',
					'baseVersion' => (int)$updated['data']['version'] + 10,
					'fields' => ['fileIds' => [$foreignFileId]],
				],
			],
		]);
		$this->assertSame(200, $pushConflict['status'], json_encode($pushConflict['data']));
		$res0 = $pushConflict['data']['results'][0];
		$this->assertSame('conflict', $res0['status']);
		$this->assertSame(['amount', 'currency'], $res0['conflictFields']);
		$this->assertSame('Updated offline note', $res0['server']['notes']);
		$this->assertSame(92.5, $res0['server']['amount']);
		$this->assertCount(2, $res0['server']['attachments']);

		$res1 = $pushConflict['data']['results'][1];
		$this->assertSame('conflict', $res1['status']);
		$this->assertSame(['budgetAmount', 'budgetCurrency'], $res1['conflictFields']);
		$this->assertSame(1250.5, $res1['server']['budgetAmount']);

		$res2 = $pushConflict['data']['results'][2];
		$this->assertSame('rejected', $res2['status']);
		$this->assertSame('validation', $res2['reason']);
		$this->assertArrayHasKey('fileIds', $res2['server']['errors']);

		// Deleting the linked booking unlinks bookingId on the expense without deleting the expense.
		$this->assertSame(200, $this->request('DELETE', '/trips/' . $tripId . '/bookings/' . $bookingId)['status']);
		$afterBookingDelete = $this->request('GET', '/trips/' . $tripId . '/expenses')['data'];
		$this->assertCount(1, $afterBookingDelete);
		$this->assertNull($afterBookingDelete[0]['bookingId']);

		// Deleting the expense leaves the receipt file intact in Nextcloud Files (zero-copy).
		$deleted = $this->request('DELETE', '/trips/' . $tripId . '/expenses/' . $expenseId);
		$this->assertSame(200, $deleted['status']);
		$this->assertIsInt($deleted['data']['version']);
		$this->assertTrue(Server::get(IRootFolder::class)->getUserFolder($this->userId)->nodeExists('ReceiptDocs/dinner-receipt.pdf'));

		// Re-create expense, delete the receipt in Files: missing=true gracefully & edits still succeed.
		$recreated = $this->request('POST', '/trips/' . $tripId . '/expenses', [
			'category' => 'transport',
			'title' => 'Train pass',
			'amount' => 120,
			'currency' => 'CHF',
			'fileIds' => [$receiptId],
		]);
		$this->assertSame(201, $recreated['status']);
		$recreatedId = (string)$recreated['data']['id'];
		Server::get(IRootFolder::class)->getUserFolder($this->userId)->get('ReceiptDocs/dinner-receipt.pdf')->delete();

		$listed = $this->request('GET', '/trips/' . $tripId . '/expenses')['data'];
		$this->assertCount(1, $listed);
		$this->assertTrue($listed[0]['attachments'][0]['missing']);
		$this->assertNull($listed[0]['attachments'][0]['size']);
		$this->assertNull($listed[0]['attachments'][0]['etag']);

		$editMissing = $this->request('PUT', '/trips/' . $tripId . '/expenses/' . $recreatedId, [
			'notes' => 'Still editable',
			'fileIds' => [$receiptId],
		]);
		$this->assertSame(200, $editMissing['status'], json_encode($editMissing['data']));

		// Deleting the trip cascades and tombstones live expenses in `/sync/pull`.
		$cursorBeforeTripDelete = (int)$this->request('GET', '/sync/pull?cursor=0')['data']['cursor'];
		$this->assertSame(200, $this->request('DELETE', '/trips/' . $tripId)['status']);
		$this->assertSame(404, $this->request('GET', '/trips/' . $tripId . '/expenses')['status']);

		$pullAfterTripDelete = $this->request('GET', '/sync/pull?cursor=' . $cursorBeforeTripDelete)['data'];
		$this->assertSame([$recreatedId], $pullAfterTripDelete['deleted']['expenses']);
	}
}
