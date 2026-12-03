<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\BackgroundJob;

use OCA\Tripbook\UserMigration\TripPhotoFileLinker;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\QueuedJob;

/**
 * Brings back the photos of trips of a user import once the import has finished
 * (TripPhotoFileLinker). Arguments: {userId, photos, covers}.
 *
 * @psalm-import-type TripPhotoRecord from TripPhotoFileLinker
 */
final class LinkTripPhotoFiles extends QueuedJob {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		ITimeFactory $time,
		private readonly TripPhotoFileLinker $linker,
	) {
		parent::__construct($time);
	}

	/** @param mixed $argument */
	#[\Override]
	protected function run($argument): void {
		$userId = is_array($argument) ? ($argument['userId'] ?? null) : null;
		$photos = is_array($argument) ? ($argument['photos'] ?? null) : null;
		$covers = is_array($argument) ? ($argument['covers'] ?? []) : [];
		if (!is_string($userId) || !is_array($photos) || !is_array($covers)) {
			return;
		}
		/** @var list<TripPhotoRecord> $records the importer queued them in this shape */
		$records = $photos;
		/** @var array<string, string> $coverIds cover photo id by trip id */
		$coverIds = $covers;
		$this->linker->link($userId, $records, $coverIds);
	}
}
