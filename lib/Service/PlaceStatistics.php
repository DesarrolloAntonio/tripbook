<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

use OCA\Tripbook\Db\MembershipRepository;
use OCA\Tripbook\Db\PlaceRepository;
use OCA\Tripbook\ResponseDefinitions;
use OCA\Tripbook\Sync\Validator\PlaceValidator;

/**
 * Counts of the user's live places, for the filter badges of the web UI.
 *
 * @psalm-import-type TripbookStats from ResponseDefinitions
 */
final class PlaceStatistics {

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly PlaceRepository $places,
		private readonly MembershipRepository $memberships,
	) {
	}

	/** @return TripbookStats */
	public function forUser(string $userId): array {
		$byStatus = $this->places->countByStatus($userId);
		return [
			'all' => array_sum($byStatus),
			'planned' => $byStatus[PlaceValidator::STATUS_PLANNED] ?? 0,
			'visited' => $byStatus[PlaceValidator::STATUS_VISITED] ?? 0,
			'categories' => $this->places->countByCategory($userId),
			'collections' => $this->memberships->countByCollection($userId),
		];
	}
}
