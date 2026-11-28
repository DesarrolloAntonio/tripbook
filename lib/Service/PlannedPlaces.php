<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

use OCA\Tripbook\Db\PlaceFilter;
use OCA\Tripbook\Db\PlaceListRow;
use OCA\Tripbook\Db\PlaceRepository;
use OCA\Tripbook\Db\UserStateRepository;
use OCA\Tripbook\Sync\Validator\PlaceValidator;

/**
 * The places the user still wants to visit, the most promising first.
 */
final class PlannedPlaces {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly PlaceRepository $places,
		private readonly UserStateRepository $states,
	) {
	}

	/**
	 * The nearest first when the user has a home (places without a drive time follow), else the most recently changed.
	 *
	 * @return list<PlaceListRow>
	 */
	public function find(string $userId, int $limit): array {
		$state = $this->states->find($userId);
		$hasHome = $state !== null && $state->homeLat !== null && $state->homeLon !== null;
		$sort = $hasHome ? PlaceFilter::SORT_TRAVEL : PlaceFilter::SORT_UPDATED;
		return $this->places->search($userId, new PlaceFilter(
			status: PlaceValidator::STATUS_PLANNED,
			sort: $sort,
			order: PlaceFilter::defaultOrder($sort),
			limit: max(1, $limit),
		));
	}
}
