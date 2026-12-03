<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Sync;

use OCA\Tripbook\Db\Place;
use OCA\Tripbook\Db\SyncEntity;

/**
 * Extra work done when a row is tombstoned (e.g. a place's memberships and photos).
 *
 * Runs inside the writer's transaction, after the row was saved with deleted = true.
 * Every row it changes must be stamped with $version through RowStamper::stamp() so the
 * whole cascade shares the mutation's single version. Throwing rolls everything back.
 */
interface DeleteCascade {
	public function afterDelete(string $userId, SyncEntity $deleted, int $version): void;
}
