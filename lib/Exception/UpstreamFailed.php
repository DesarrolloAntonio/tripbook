<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Exception;

/** An external service (geocoding) did not answer usefully. */
final class UpstreamFailed extends \RuntimeException {
}
