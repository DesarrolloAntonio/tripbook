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
use OCA\Tripbook\Service\TravelQueue;

/**
 * Queues a travel time calculation (RecalculateTravel) when a place gets other coordinates
 * (creation included) or is deleted, so that its travel row follows.
 *
 * Only queues, and only after the commit (AfterCommit): the calculation makes network calls
 * and writes the travel row in its own transaction, so it must neither run inside the
 * writer's transaction nor happen for a rolled back write.
 */
final class TravelHook implements WriteHook, DeleteCascade {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly AfterCommit $afterCommit,
		private readonly TravelQueue $queue,
	) {
	}

	#[\Override]
	public function afterWrite(string $userId, Place|Collection|Membership|Photo|Category $row, int $version, array $changed): void {
		if ($row instanceof Place && array_intersect(['latitude', 'longitude'], $changed) !== []) {
			$this->queueAfterCommit($userId, $row->id);
		}
	}

	#[\Override]
	public function afterDelete(string $userId, Place|Collection|Membership|Photo|Category $deleted, int $version): void {
		if ($deleted instanceof Place) {
			$this->queueAfterCommit($userId, $deleted->id);
		}
	}

	private function queueAfterCommit(string $userId, string $placeId): void {
		$this->afterCommit->defer(fn () => $this->queue->enqueuePlace($userId, $placeId));
	}
}
