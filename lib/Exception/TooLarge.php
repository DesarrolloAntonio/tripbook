<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Exception;

/** Content (an upload or a download) is larger than allowed. */
final class TooLarge extends \RuntimeException {
}
