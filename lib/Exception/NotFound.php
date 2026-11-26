<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Exception;

/**
 * The entity does not exist for this user: unknown, deleted or owned by someone else
 * (indistinguishable on purpose).
 */
final class NotFound extends \RuntimeException {
}
