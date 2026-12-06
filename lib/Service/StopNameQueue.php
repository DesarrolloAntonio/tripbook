<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

use OCA\Tripbook\BackgroundJob\NameStops;
use OCP\BackgroundJob\IJobList;

class StopNameQueue {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly IJobList $jobs,
	) {
	}

	/**
	 * Has the unnamed stops of the trip named in the background.
	 *
	 * @param ?string $afterStopId the stop an earlier job ended at
	 * @param int $failures how many times in a row the geocoding service has failed
	 * @param ?int $runAfter Unix time before which the job must not run
	 */
	public function enqueue(string $userId, string $tripId, ?string $afterStopId = null, int $failures = 0, ?int $runAfter = null): void {
		$argument = ['userId' => $userId, 'tripId' => $tripId, 'afterStopId' => $afterStopId, 'failures' => $failures];
		if ($runAfter === null) {
			$this->jobs->add(NameStops::class, $argument);
		} else {
			$this->jobs->scheduleAfter(NameStops::class, $runAfter, $argument);
		}
	}
}
