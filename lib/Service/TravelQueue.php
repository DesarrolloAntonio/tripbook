<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Viajes contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Viajes\Service;

use OCA\Viajes\BackgroundJob\RecalculateTravel;
use OCP\BackgroundJob\IJobList;

/**
 * Queues travel time calculations. Call it only after the database transaction that made
 * them necessary committed (see AfterCommit); the job list dedups identical arguments.
 */
class TravelQueue {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly IJobList $jobs,
	) {
	}

	public function enqueuePlace(string $userId, string $placeId): void {
		$this->jobs->add(RecalculateTravel::class, ['userId' => $userId, 'placeId' => $placeId]);
	}

	/** All the user's places, e.g. after the home changed. */
	public function enqueueUser(string $userId): void {
		$this->jobs->add(RecalculateTravel::class, ['userId' => $userId]);
	}

	/** Only the places whose travel failed or never finished. */
	public function enqueueUnfinished(string $userId): void {
		$this->jobs->add(RecalculateTravel::class, ['userId' => $userId, 'unfinishedOnly' => true]);
	}
}
