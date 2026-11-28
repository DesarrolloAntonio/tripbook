<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Exception;

/** The file is locked (being written or synced by someone else); trying again later may work. */
final class FileLocked extends \RuntimeException {
}
