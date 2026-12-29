<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Sync;

use OCA\Tripbook\Db\SyncEntity;

/**
 * Optional extension for MutationGuard implementations that need external (non-DB) lookups,
 * such as checking Nextcloud Files. EntityWriter calls prefetch() before opening its database
 * transaction so filesystem I/O never holds database locks.
 */
interface ExternalPrefetchGuard extends MutationGuard {
	/**
	 * Resolves external facts needed by checkWithContext() before a DB transaction starts.
	 *
	 * @param array<array-key, mixed> $rawFields unvalidated submitted fields
	 * @return array<string, mixed> opaque context passed to checkWithContext()
	 */
	public function prefetch(string $userId, string $id, array $rawFields): array;

	/**
	 * @param array<string, mixed> $fields normalized submitted fields
	 * @param array<string, mixed> $context returned by prefetch()
	 * @return ApplyResult|null a rejected result (nothing is written), or null to continue
	 */
	public function checkWithContext(string $userId, string $id, array $fields, ?SyncEntity $current, array $context): ?ApplyResult;
}
