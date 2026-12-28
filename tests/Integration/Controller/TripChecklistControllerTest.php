<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Integration\Controller;

use OCA\Tripbook\Sync\Uuid;

final class TripChecklistControllerTest extends OcsHttpTestCase {
	public function testChecklistCrudTemplatesSyncAndCascadeOnTripDelete(): void {
		$trip = $this->request('POST', '/trips', ['name' => 'Lisbon'])['data'];
		$tripId = (string)$trip['id'];

		// Starts empty, inaccessible to another user.
		$initial = $this->request('GET', '/trips/' . $tripId . '/checklist');
		$this->assertSame(200, $initial['status']);
		$this->assertSame([], $initial['data']);
		$this->assertSame(404, $this->request('GET', '/trips/' . $tripId . '/checklist', null, [], $this->otherUserId)['status']);

		// Add item and reject invalid payload.
		$bad = $this->request('POST', '/trips/' . $tripId . '/checklist', ['label' => '  ', 'quantity' => 0]);
		$this->assertSame(400, $bad['status']);

		$created = $this->request('POST', '/trips/' . $tripId . '/checklist', [
			'label' => 'Passport',
			'category' => 'Documents',
			'quantity' => 1,
		]);
		$this->assertSame(201, $created['status'], json_encode($created['data']));
		$itemId = (string)$created['data']['id'];
		$this->assertIsInt($created['data']['version']);
		$this->assertIsString($created['data']['updatedAt']);
		$this->assertSame('"' . $created['data']['version'] . '"', $created['headers']['etag'] ?? null);

		// Toggle checked.
		$updated = $this->request('PUT', '/trips/' . $tripId . '/checklist/' . $itemId, ['checked' => true]);
		$this->assertSame(200, $updated['status']);
		$this->assertTrue($updated['data']['checked']);
		$this->assertGreaterThan($created['data']['version'], $updated['data']['version']);

		// Apply a batch of items (skips duplicate Passport).
		$applied = $this->request('POST', '/trips/' . $tripId . '/checklist/apply', [
			'items' => [
				['category' => 'Documents', 'label' => 'passport', 'quantity' => 1],
				['category' => 'Tech', 'label' => 'Power bank', 'quantity' => 1],
			],
		]);
		$this->assertSame(201, $applied['status'], json_encode($applied['data']));
		$this->assertSame(1, $applied['data']['added']);
		$this->assertCount(2, $applied['data']['items']);

		// Pull reflects REST writes with version and updatedAt.
		$pullBeforeClear = $this->request('GET', '/sync/pull?cursor=0')['data'];
		$this->assertCount(2, $pullBeforeClear['changes']['checklistItems']);
		$cursorAfterCreate = (int)$pullBeforeClear['cursor'];

		// Clear checked tombstones Passport, keeps Power bank.
		$cleared = $this->request('POST', '/trips/' . $tripId . '/checklist/clear-checked');
		$this->assertSame(200, $cleared['status']);
		$this->assertSame(1, $cleared['data']['removed']);

		$pullAfterClear = $this->request('GET', '/sync/pull?cursor=' . $cursorAfterCreate)['data'];
		$this->assertSame([$itemId], $pullAfterClear['deleted']['checklistItems']);

		$afterClear = $this->request('GET', '/trips/' . $tripId . '/checklist');
		$this->assertCount(1, $afterClear['data']);
		$powerBankId = (string)$afterClear['data'][0]['id'];
		$this->assertSame('Power bank', $afterClear['data'][0]['label']);

		// Reusable templates CRUD including PUT update.
		$tpl = $this->request('POST', '/checklist-templates', [
			'name' => 'City break',
			'items' => [['category' => 'Tech', 'label' => 'Adapter', 'quantity' => 1]],
		]);
		$this->assertSame(201, $tpl['status'], json_encode($tpl['data']));
		$tplId = (string)$tpl['data']['id'];
		$this->assertIsString($tpl['data']['updatedAt']);
		$this->assertCount(1, $this->request('GET', '/checklist-templates')['data']);

		$tplUpdated = $this->request('PUT', '/checklist-templates/' . $tplId, [
			'name' => 'Weekend city break',
			'items' => [
				['category' => 'Tech', 'label' => 'Adapter', 'quantity' => 1],
				['category' => 'Docs', 'label' => 'ID', 'quantity' => 1],
			],
		]);
		$this->assertSame(200, $tplUpdated['status'], json_encode($tplUpdated['data']));
		$this->assertSame('Weekend city break', $tplUpdated['data']['name']);
		$this->assertCount(2, $tplUpdated['data']['items']);

		// Push sync creates a checklistItem and updates the checklistTemplate.
		$clientId = Uuid::v7();
		$pushedItemId = Uuid::v7();
		$push = $this->request('POST', '/sync/push', [
			'clientId' => $clientId,
			'mutations' => [
				[
					'mutationId' => 1,
					'type' => 'checklistItem',
					'id' => $pushedItemId,
					'op' => 'upsert',
					'baseVersion' => null,
					'fields' => ['tripId' => $tripId, 'label' => 'Sunglasses', 'category' => 'Clothing', 'quantity' => 1],
				],
				[
					'mutationId' => 2,
					'type' => 'checklistTemplate',
					'id' => $tplId,
					'op' => 'upsert',
					'baseVersion' => $tplUpdated['data']['version'],
					'fields' => ['name' => 'Synced template'],
				],
			],
		]);
		$this->assertSame(200, $push['status'], json_encode($push['data']));
		$this->assertSame('applied', $push['data']['results'][0]['status']);
		$this->assertSame('applied', $push['data']['results'][1]['status']);
		$this->assertSame('Synced template', $push['data']['results'][1]['server']['name']);

		$this->assertSame(404, $this->request('DELETE', '/checklist-templates/' . $tplId, null, [], $this->otherUserId)['status']);
		$deletedTpl = $this->request('DELETE', '/checklist-templates/' . $tplId);
		$this->assertSame(200, $deletedTpl['status']);
		$this->assertIsInt($deletedTpl['data']['version']);
		$this->assertSame([], $this->request('GET', '/checklist-templates')['data']);

		// Deleting the trip cascades and tombstones its live checklist items in the same version.
		$cursorBeforeTripDelete = (int)$this->request('GET', '/sync/pull?cursor=0')['data']['cursor'];
		$this->assertSame(200, $this->request('DELETE', '/trips/' . $tripId)['status']);
		$this->assertSame(404, $this->request('GET', '/trips/' . $tripId . '/checklist')['status']);

		$pullAfterTripDelete = $this->request('GET', '/sync/pull?cursor=' . $cursorBeforeTripDelete)['data'];
		$this->assertSame([$tripId], $pullAfterTripDelete['deleted']['trips']);
		$this->assertEqualsCanonicalizing([$powerBankId, $pushedItemId], $pullAfterTripDelete['deleted']['checklistItems']);
	}
}
