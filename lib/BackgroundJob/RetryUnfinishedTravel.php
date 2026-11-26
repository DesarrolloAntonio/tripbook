<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\BackgroundJob;

use OCA\Tripbook\Db\TravelRepository;
use OCA\Tripbook\Service\TravelQueue;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;

/**
 * Daily: queues a retry for every user with travel rows in status `failed` (the routing
 * service was down) or `pending` (the job that should have finished them was lost).
 *
 * @psalm-suppress UnusedClass run by the job list
 */
final class RetryUnfinishedTravel extends TimedJob {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		ITimeFactory $time,
		private readonly TravelRepository $travel,
		private readonly TravelQueue $queue,
	) {
		parent::__construct($time);
		$this->setInterval(24 * 3600);
		$this->setTimeSensitivity(self::TIME_INSENSITIVE);
	}

	/** @param mixed $argument */
	#[\Override]
	protected function run($argument): void {
		foreach ($this->travel->findUserIdsWithUnfinished() as $userId) {
			$this->queue->enqueueUnfinished($userId);
		}
	}
}
