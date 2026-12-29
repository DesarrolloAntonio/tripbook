<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Exception;

/** Thrown when Immich rejects a write request with 401/403 (read-only API key). */
final class ImmichForbidden extends \RuntimeException {
}
