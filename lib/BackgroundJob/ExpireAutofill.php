<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\BackgroundJob;

use OCA\Tripbook\Autofill\AutofillService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;

/**
 * Ends autofill requests that are stuck running (see AutofillService::expireStale()).
 *
 * @psalm-suppress UnusedClass run by the job list
 */
final class ExpireAutofill extends TimedJob {
	public const int INTERVAL_SECONDS = 300;

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		ITimeFactory $time,
		private readonly AutofillService $autofill,
	) {
		parent::__construct($time);
		$this->setInterval(self::INTERVAL_SECONDS);
	}

	/** @param mixed $argument */
	#[\Override]
	protected function run($argument): void {
		$this->autofill->expireStale();
	}
}
