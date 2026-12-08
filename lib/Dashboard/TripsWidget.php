<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Dashboard;

use OCA\Tripbook\Service\PlaceLinks;
use OCP\Dashboard\IAPIWidgetV2;
use OCP\Dashboard\IButtonWidget;
use OCP\Dashboard\IIconWidget;
use OCP\Dashboard\Model\WidgetButton;
use OCP\Dashboard\Model\WidgetItems;
use OCP\IL10N;

/**
 * The user's upcoming and recent trips, on the Nextcloud dashboard.
 */
final class TripsWidget implements IAPIWidgetV2, IIconWidget, IButtonWidget {
	public const string WIDGET_ID = 'tripbook_trips';
	private const int DEFAULT_LIMIT = 7;
	private const int ORDER = 21;

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly IL10N $l10n,
		private readonly PlaceLinks $links,
		private readonly TripItems $items,
	) {
	}

	#[\Override]
	public function getId(): string {
		return self::WIDGET_ID;
	}

	#[\Override]
	public function getTitle(): string {
		return $this->l10n->t('Trips');
	}

	#[\Override]
	public function getOrder(): int {
		return self::ORDER;
	}

	/** Empty: the icon is the image of getIconUrl(). */
	#[\Override]
	public function getIconClass(): string {
		return '';
	}

	#[\Override]
	public function getIconUrl(): string {
		return $this->links->appIcon();
	}

	#[\Override]
	public function getUrl(): ?string {
		return $this->links->trips();
	}

	/** The widget is built from the API; there is no script to load. */
	#[\Override]
	public function load(): void {
	}

	/** $since is ignored: the list is short and always shown whole. */
	#[\Override]
	public function getItemsV2(string $userId, ?string $since = null, int $limit = self::DEFAULT_LIMIT): WidgetItems {
		return $this->items->build($userId, $limit);
	}

	#[\Override]
	public function getWidgetButtons(string $userId): array {
		return [
			new WidgetButton(WidgetButton::TYPE_MORE, $this->links->trips(), $this->l10n->t('All trips')),
		];
	}
}
