<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Viajes contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Viajes\Sync;

use OCA\Viajes\Db\Collection;
use OCA\Viajes\Db\Membership;
use OCA\Viajes\Db\Photo;
use OCA\Viajes\Db\Place;

/**
 * Extra work done when a live row was created or changed (e.g. a photo stamps its place).
 *
 * Runs inside the writer's transaction, after the row was saved; same rules as
 * DeleteCascade: every extra row changed is stamped with $version through RowStamper.
 */
interface WriteHook {
	/** @param list<string> $changed names of the fields that were set (all submitted fields on create) */
	public function afterWrite(string $userId, Place|Collection|Membership|Photo $row, int $version, array $changed): void;
}
