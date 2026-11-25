<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Viajes contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Viajes\Exception;

/**
 * A sync clientId that is registered to another user.
 */
final class ClientForbidden extends \RuntimeException {
	public function __construct(string $clientId) {
		parent::__construct('Sync client ' . $clientId . ' belongs to another user');
	}
}
