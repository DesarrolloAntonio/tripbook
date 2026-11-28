<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Exception;

/** A stream could not be read to its end (the client or the remote host dropped it). */
final class UnreadableStream extends \RuntimeException {
}
