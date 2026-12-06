<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\BackgroundJob;

use OCA\Tripbook\Exception\UpstreamFailed;
use OCA\Tripbook\Service\StopNameQueue;
use OCA\Tripbook\Service\StopNames;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\QueuedJob;
use OCP\IUserManager;
use OCP\L10N\IFactory;

/**
 * Names the unnamed stops of a trip, some per run so that other jobs get their turn; a run
 * queues the next one. When the geocoding service fails it tries again later, a few times.
 */
final class NameStops extends QueuedJob {
	/** Stops asked about per run: under a minute at the pace of the public geocoding service. */
	public const int STOPS_PER_RUN = 40;
	public const int MAX_FAILURES = 3;
	public const int RETRY_AFTER_SECONDS = 600;

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		ITimeFactory $time,
		private readonly StopNames $names,
		private readonly StopNameQueue $queue,
		private readonly IUserManager $users,
		private readonly IFactory $l10nFactory,
	) {
		parent::__construct($time);
	}

	/** @param mixed $argument */
	#[\Override]
	protected function run($argument): void {
		$userId = self::text($argument, 'userId');
		$tripId = self::text($argument, 'tripId');
		if ($userId === null || $tripId === null) {
			return;
		}
		$after = self::text($argument, 'afterStopId');
		/** @var mixed $failed */
		$failed = is_array($argument) ? $argument['failures'] ?? 0 : 0;
		$failures = is_int($failed) ? $failed : 0;
		try {
			$next = $this->names->nameNext($userId, $tripId, $after, self::STOPS_PER_RUN, $this->l10nFactory->getUserLanguage($this->users->get($userId)))->next;
		} catch (UpstreamFailed) {
			if ($failures + 1 < self::MAX_FAILURES) {
				$this->queue->enqueue($userId, $tripId, $after, $failures + 1, $this->time->getTime() + self::RETRY_AFTER_SECONDS);
			}
			return;
		}
		if ($next !== null) {
			$this->queue->enqueue($userId, $tripId, $next);
		}
	}

	private static function text(mixed $argument, string $key): ?string {
		/** @var mixed $value */
		$value = is_array($argument) ? $argument[$key] ?? null : null;
		return is_string($value) ? $value : null;
	}
}
