<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\BackgroundJob;

use OCA\Tripbook\Autofill\AutofillService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\QueuedJob;

/**
 * Argument: `{id}` of an autofill request. Drafts it here rather than in the web request:
 * external services and the AI can take long.
 *
 * @psalm-suppress UnusedClass run by the job list
 */
final class RunAutofill extends QueuedJob {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		ITimeFactory $time,
		private readonly AutofillService $autofill,
	) {
		parent::__construct($time);
	}

	/** @param mixed $argument */
	#[\Override]
	protected function run($argument): void {
		/** @var mixed $id */
		$id = is_array($argument) ? ($argument['id'] ?? null) : null;
		if (is_string($id)) {
			$this->autofill->run($id);
		}
	}
}
