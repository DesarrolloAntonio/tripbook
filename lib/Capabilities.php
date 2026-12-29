<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook;

use OCP\Capabilities\ICapability;

/**
 * What a client can learn from /ocs/v2.php/cloud/capabilities: the REST API version and the
 * sync protocol version it speaks (docs/sync-protocol.md).
 *
 * @psalm-suppress UnusedClass registered in Application::register()
 */
final class Capabilities implements ICapability {
	public const string API_VERSION = '1.0';
	public const int SYNC_PROTOCOL = 1;

	/**
	 * @return array{tripbook: array{apiVersion: string, syncProtocol: int, trips: bool, checklists: bool, bookings: bool, expenses: bool}}
	 */
	#[\Override]
	public function getCapabilities(): array {
		return ['tripbook' => [
			'apiVersion' => self::API_VERSION,
			'syncProtocol' => self::SYNC_PROTOCOL,
			'trips' => true,
			'checklists' => true,
			'bookings' => true,
			'expenses' => true,
		]];
	}
}
