<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\BackgroundJob;

use OCA\Tripbook\Service\TravelService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\QueuedJob;

/**
 * Argument: `{userId, placeId?, unfinishedOnly?, afterPlaceId?}`. With a `placeId` one place is refreshed,
 * otherwise all the user's places (or only the failed/unfinished ones).
 *
 * @psalm-suppress UnusedClass run by the job list
 */
final class RecalculateTravel extends QueuedJob {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		ITimeFactory $time,
		private readonly TravelService $travel,
	) {
		parent::__construct($time);
	}

	/** @param mixed $argument */
	#[\Override]
	protected function run($argument): void {
		if (!is_array($argument)) {
			return;
		}
		/** @var mixed $userId */
		$userId = $argument['userId'] ?? null;
		/** @var mixed $placeId */
		$placeId = $argument['placeId'] ?? null;
		if (!is_string($userId)) {
			return;
		}
		/** @var mixed $after */
		$after = $argument['afterPlaceId'] ?? null;
		if (is_string($placeId)) {
			$this->travel->refresh($userId, $placeId);
		} else {
			$this->travel->refreshAll($userId, ($argument['unfinishedOnly'] ?? false) === true, is_string($after) && $after !== '' ? $after : null);
		}
	}
}
