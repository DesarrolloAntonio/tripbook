<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Integration\Controller;

final class TripChecklistControllerTest extends OcsHttpTestCase {
	public function testChecklistCrudApplyTemplateClearAndCascadeOnTripDelete(): void {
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

		// Toggle checked.
		$updated = $this->request('PUT', '/trips/' . $tripId . '/checklist/' . $itemId, ['checked' => true]);
		$this->assertSame(200, $updated['status']);
		$this->assertTrue($updated['data']['checked']);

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

		// Clear checked removes Passport, keeps Power bank.
		$cleared = $this->request('POST', '/trips/' . $tripId . '/checklist/clear-checked');
		$this->assertSame(200, $cleared['status']);
		$this->assertSame(1, $cleared['data']['removed']);

		$afterClear = $this->request('GET', '/trips/' . $tripId . '/checklist');
		$this->assertCount(1, $afterClear['data']);
		$this->assertSame('Power bank', $afterClear['data'][0]['label']);

		// Reusable templates CRUD.
		$tpl = $this->request('POST', '/checklist-templates', [
			'name' => 'City break',
			'items' => [['category' => 'Tech', 'label' => 'Adapter', 'quantity' => 1]],
		]);
		$this->assertSame(201, $tpl['status'], json_encode($tpl['data']));
		$tplId = (string)$tpl['data']['id'];
		$this->assertCount(1, $this->request('GET', '/checklist-templates')['data']);
		$this->assertSame(404, $this->request('DELETE', '/checklist-templates/' . $tplId, null, [], $this->otherUserId)['status']);
		$this->assertSame(200, $this->request('DELETE', '/checklist-templates/' . $tplId)['status']);
		$this->assertSame([], $this->request('GET', '/checklist-templates')['data']);

		// Deleting the trip cascades and removes its checklist items.
		$this->assertSame(200, $this->request('DELETE', '/trips/' . $tripId)['status']);
		$this->assertSame(404, $this->request('GET', '/trips/' . $tripId . '/checklist')['status']);
	}
}
