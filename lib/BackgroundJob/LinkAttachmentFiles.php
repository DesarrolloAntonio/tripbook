<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\BackgroundJob;

use OCA\Tripbook\UserMigration\AttachmentFileLinker;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\QueuedJob;

/**
 * Links imported booking and expense attachments once the user's Files have been imported
 * (AttachmentFileLinker). Arguments: {userId, records}.
 *
 * @psalm-import-type AttachmentRecord from AttachmentFileLinker
 */
final class LinkAttachmentFiles extends QueuedJob {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		ITimeFactory $time,
		private readonly AttachmentFileLinker $linker,
	) {
		parent::__construct($time);
	}

	/** @param mixed $argument */
	#[\Override]
	protected function run($argument): void {
		$userId = is_array($argument) ? ($argument['userId'] ?? null) : null;
		$records = is_array($argument) ? ($argument['records'] ?? null) : null;
		if (!is_string($userId) || !is_array($records)) {
			return;
		}
		/** @var list<AttachmentRecord> $typed the importer queued them in this shape */
		$typed = $records;
		$this->linker->link($userId, $typed);
	}
}
