<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Dashboard;

use OCA\Tripbook\AppInfo\Application;
use OCA\Tripbook\Service\PlaceLinks;
use OCP\Dashboard\IAPIWidgetV2;
use OCP\Dashboard\IButtonWidget;
use OCP\Dashboard\IIconWidget;
use OCP\Dashboard\Model\WidgetButton;
use OCP\Dashboard\Model\WidgetItems;
use OCP\IL10N;
use OCP\IURLGenerator;

/**
 * The places the user plans to visit, on the Nextcloud dashboard.
 */
final class PlannedPlacesWidget implements IAPIWidgetV2, IIconWidget, IButtonWidget {
	private const int DEFAULT_LIMIT = 7;
	private const int ORDER = 20;

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly IL10N $l10n,
		private readonly IURLGenerator $urls,
		private readonly PlaceLinks $links,
		private readonly PlannedPlaceItems $items,
	) {
	}

	#[\Override]
	public function getId(): string {
		return Application::APP_ID;
	}

	#[\Override]
	public function getTitle(): string {
		return $this->l10n->t('Places to visit');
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
		return $this->urls->getAbsoluteURL($this->urls->imagePath(Application::APP_ID, 'app-dark.svg'));
	}

	#[\Override]
	public function getUrl(): ?string {
		return $this->links->app();
	}

	/** The widget is built from the API; there is no script to load. */
	#[\Override]
	public function load(): void {
	}

	/** $since is ignored: the list is short and always shown whole. */
	#[\Override]
	public function getItemsV2(string $userId, ?string $since = null, int $limit = self::DEFAULT_LIMIT): WidgetItems {
		return $this->items->forUser($userId, $limit);
	}

	#[\Override]
	public function getWidgetButtons(string $userId): array {
		return [
			new WidgetButton(WidgetButton::TYPE_NEW, $this->links->newPlace(), $this->l10n->t('New place')),
			new WidgetButton(WidgetButton::TYPE_MORE, $this->links->app(), $this->l10n->t('Open Tripbook')),
		];
	}
}
