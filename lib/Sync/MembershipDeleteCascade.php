<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Sync;

use OCA\Tripbook\Db\Category;
use OCA\Tripbook\Db\Collection;
use OCA\Tripbook\Db\Membership;
use OCA\Tripbook\Db\MembershipRepository;
use OCA\Tripbook\Db\Photo;
use OCA\Tripbook\Db\Place;

/**
 * Deleting a place or a collection tombstones its live memberships with the same version.
 */
final class MembershipDeleteCascade implements DeleteCascade {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly MembershipRepository $memberships,
		private readonly RowStamper $stamper,
	) {
	}

	#[\Override]
	public function afterDelete(string $userId, Place|Collection|Membership|Photo|Category $deleted, int $version): void {
		$rows = match (true) {
			$deleted instanceof Place => $this->memberships->findByPlace($userId, $deleted->id),
			$deleted instanceof Collection => $this->memberships->findByCollection($userId, $deleted->id),
			default => [],
		};
		foreach ($rows as $membership) {
			if ($membership->deleted) {
				continue;
			}
			$membership->deleted = true;
			$this->stamper->stamp($membership, $version);
			$this->memberships->update($membership);
		}
	}
}
