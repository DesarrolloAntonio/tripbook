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
use OCA\Tripbook\Db\PlaceRepository;
use OCA\Tripbook\Service\PlaceReferenceCache;

/**
 * Refreshes the link previews of a place when the place, one of its photos or its custom
 * category is written or deleted (a rename, another cover, a deletion). Only after the commit
 * (AfterCommit): a rolled back write changed nothing, and a preview rebuilt before the commit
 * would be cached with the old data.
 */
final class ReferenceCacheHook implements WriteHook, DeleteCascade {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly AfterCommit $afterCommit,
		private readonly PlaceReferenceCache $cache,
		private readonly PlaceRepository $places,
	) {
	}

	#[\Override]
	public function afterWrite(string $userId, Place|Collection|Membership|Photo|Category $row, int $version, array $changed): void {
		$this->invalidateAfterCommit($userId, $row);
	}

	#[\Override]
	public function afterDelete(string $userId, Place|Collection|Membership|Photo|Category $deleted, int $version): void {
		$this->invalidateAfterCommit($userId, $deleted);
	}

	private function invalidateAfterCommit(string $userId, Place|Collection|Membership|Photo|Category $row): void {
		$placeIds = match (true) {
			$row instanceof Place => [$row->id],
			$row instanceof Photo => [$row->placeId],
			$row instanceof Category => array_map(static fn (Place $place): string => $place->id, $this->places->findLiveByCategory($userId, $row->id)),
			default => [],
		};
		foreach ($placeIds as $placeId) {
			$this->afterCommit->defer(fn () => $this->cache->invalidate($placeId));
		}
	}
}
