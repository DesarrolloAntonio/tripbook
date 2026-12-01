<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Sync;

use OCA\Tripbook\Db\Category;
use OCA\Tripbook\Db\Collection;
use OCA\Tripbook\Db\Membership;
use OCA\Tripbook\Db\Photo;
use OCA\Tripbook\Db\Place;

/**
 * Pre-write checks of an entity type that need the database (e.g. "the parent exists").
 *
 * Called by EntityWriter inside its transaction, after the submitted fields were validated
 * and before anything is written, for creates ($current = null) and for upserts of a live row.
 */
interface MutationGuard {
	/**
	 * @param array<string, mixed> $fields normalized submitted fields
	 * @return ApplyResult|null a rejected result (nothing is written), or null to continue
	 */
	public function check(string $userId, string $id, array $fields, Place|Collection|Membership|Photo|Category|null $current): ?ApplyResult;
}
