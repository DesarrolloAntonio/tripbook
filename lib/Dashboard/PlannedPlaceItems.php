<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Dashboard;

use OCA\Tripbook\Db\PlaceListRow;
use OCA\Tripbook\Service\DriveTime;
use OCA\Tripbook\Service\PlaceCovers;
use OCA\Tripbook\Service\PlaceLinks;
use OCA\Tripbook\Service\PlannedPlaces;
use OCP\Dashboard\Model\WidgetItem;
use OCP\Dashboard\Model\WidgetItems;
use OCP\IL10N;

/**
 * What the dashboard widget lists: a user's planned places with their drive time or location.
 */
final class PlannedPlaceItems {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly IL10N $l10n,
		private readonly PlannedPlaces $planned,
		private readonly DriveTime $driveTime,
		private readonly PlaceCovers $covers,
		private readonly PlaceLinks $links,
	) {
	}

	public function build(string $userId, int $limit): WidgetItems {
		$rows = $this->planned->find($userId, $limit);
		$previews = $this->covers->previews($userId, array_map(static fn (PlaceListRow $row) => $row->place, $rows));
		$icon = $this->links->appIcon();

		$items = array_map(
			fn (PlaceListRow $row): WidgetItem => new WidgetItem(
				$row->place->name,
				$this->subtitle($row),
				$this->links->place($row->place->id),
				$previews[$row->place->id] ?? $icon,
				$row->place->id,
			),
			$rows,
		);
		return new WidgetItems($items, $this->l10n->t('No places to visit yet'));
	}

	private function subtitle(PlaceListRow $row): string {
		return $this->driveTime->ofTravel($row->travelStatus, $row->durationS) ?? $row->place->locationText ?? '';
	}
}
