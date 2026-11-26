<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Viajes contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Viajes;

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
	 * @return array{viajes: array{apiVersion: string, syncProtocol: int}}
	 */
	#[\Override]
	public function getCapabilities(): array {
		return ['viajes' => ['apiVersion' => self::API_VERSION, 'syncProtocol' => self::SYNC_PROTOCOL]];
	}
}
