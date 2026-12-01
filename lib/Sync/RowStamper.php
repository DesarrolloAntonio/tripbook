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
use OCP\AppFramework\Utility\ITimeFactory;

/**
 * Stamps syncable rows with the version of the mutation that touched them.
 *
 * EntityWriter uses it for the row of the mutation; cascades (DeleteCascade) must use it
 * for every extra row they touch, with the same version, before saving the row.
 */
final class RowStamper {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly ITimeFactory $timeFactory,
	) {
	}

	/** Server time, UTC, truncated to the second (the precision the DB keeps). */
	public function now(): \DateTimeImmutable {
		return new \DateTimeImmutable('@' . $this->timeFactory->now()->getTimestamp());
	}

	/**
	 * Sets version and updatedAt (and createdAt on a new row) and records $version as the
	 * field version of every field in $changedFields.
	 *
	 * @param list<string> $changedFields
	 */
	public function stamp(Place|Collection|Membership|Photo|Category $row, int $version, array $changedFields = []): void {
		$now = $this->now();
		if (!(new \ReflectionProperty($row, 'createdAt'))->isInitialized($row)) {
			$row->createdAt = $now;
		}
		$row->updatedAt = $now;
		$row->version = $version;
		$fieldVersions = $row->fieldVersions;
		foreach ($changedFields as $field) {
			$fieldVersions[$field] = $version;
		}
		$row->fieldVersions = $fieldVersions;
	}
}
