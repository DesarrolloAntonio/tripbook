<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Sync;

use OCA\Tripbook\Db\Collection;
use OCA\Tripbook\Db\Membership;
use OCA\Tripbook\Db\Photo;
use OCA\Tripbook\Db\Place;
use OCA\Tripbook\Service\PlaceReferenceCache;

/**
 * Refreshes the link previews of a place when the place or one of its photos is written or
 * deleted (a rename, another cover, a deletion). Only after the commit (AfterCommit): a
 * rolled back write changed nothing, and a preview rebuilt before the commit would be cached
 * with the old data.
 */
final class ReferenceCacheHook implements WriteHook, DeleteCascade {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly AfterCommit $afterCommit,
		private readonly PlaceReferenceCache $cache,
	) {
	}

	#[\Override]
	public function afterWrite(string $userId, Place|Collection|Membership|Photo $row, int $version, array $changed): void {
		$this->invalidateAfterCommit($row);
	}

	#[\Override]
	public function afterDelete(string $userId, Place|Collection|Membership|Photo $deleted, int $version): void {
		$this->invalidateAfterCommit($deleted);
	}

	private function invalidateAfterCommit(Place|Collection|Membership|Photo $row): void {
		$placeId = match (true) {
			$row instanceof Place => $row->id,
			$row instanceof Photo => $row->placeId,
			default => null,
		};
		if ($placeId !== null) {
			$this->afterCommit->defer(fn () => $this->cache->invalidate($placeId));
		}
	}
}
