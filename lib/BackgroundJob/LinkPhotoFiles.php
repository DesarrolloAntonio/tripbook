<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\BackgroundJob;

use OCA\Tripbook\UserMigration\PhotoFileLinker;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\QueuedJob;

/**
 * Gives the photos of an imported user their files, once the whole import (the files migrator
 * included) has finished. Arguments: `userId` and `paths` (photo id => path in the user's Files).
 *
 * @psalm-suppress UnusedClass run by the job list
 */
final class LinkPhotoFiles extends QueuedJob {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		ITimeFactory $time,
		private readonly PhotoFileLinker $linker,
	) {
		parent::__construct($time);
	}

	/** @param mixed $argument */
	#[\Override]
	protected function run($argument): void {
		$userId = is_array($argument) ? ($argument['userId'] ?? null) : null;
		$paths = is_array($argument) ? ($argument['paths'] ?? null) : null;
		if (!is_string($userId) || !is_array($paths)) {
			return;
		}
		/** @var array<string, string> $paths */
		$this->linker->link($userId, $paths);
	}
}
