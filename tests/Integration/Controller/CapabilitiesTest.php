<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Integration\Controller;

final class CapabilitiesTest extends OcsHttpTestCase {
	public function testServerAdvertisesTheApiAndSyncVersions(): void {
		$response = $this->request('GET', '/ocs/v2.php/cloud/capabilities');
		$this->assertSame(200, $response['status']);
		$this->assertSame(
			['apiVersion' => '1.0', 'syncProtocol' => 1, 'trips' => true, 'checklists' => true, 'bookings' => true, 'expenses' => true],
			$response['data']['capabilities']['tripbook'] ?? null,
		);
	}
}
