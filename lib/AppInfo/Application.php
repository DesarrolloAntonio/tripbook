<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\AppInfo;

use OCA\Tripbook\Capabilities;
use OCA\Tripbook\ConfigLexicon;
use OCA\Tripbook\Dashboard\PlannedPlacesWidget;
use OCA\Tripbook\Dashboard\TripsWidget;
use OCA\Tripbook\Listener\AutofillTaskListener;
use OCA\Tripbook\Listener\RenderReferenceListener;
use OCA\Tripbook\Listener\UserDeletedListener;
use OCA\Tripbook\Reference\PlaceReferenceProvider;
use OCA\Tripbook\Reference\TripReferenceProvider;
use OCA\Tripbook\Search\PlaceSearchProvider;
use OCA\Tripbook\Search\TripSearchProvider;
use OCA\Tripbook\Settings\AdminSettings;
use OCA\Tripbook\UserMigration\TripbookMigrator;
use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\Collaboration\Reference\RenderReferenceEvent;
use OCP\TaskProcessing\Events\TaskFailedEvent;
use OCP\TaskProcessing\Events\TaskSuccessfulEvent;
use OCP\User\Events\UserDeletedEvent;

/**
 * @psalm-suppress UnusedClass
 */
class Application extends App implements IBootstrap {
	public const string APP_ID = 'tripbook';
	/**
	 * The project's repository (a placeholder until it is published, see README "Before
	 * release"); its issues page is the `<bugs>` of info.xml.
	 */
	/** The icon in img/ that Nextcloud shows for the app outside it (the dark glyph; Nextcloud inverts it on dark backgrounds). */
	public const string DARK_ICON = 'app-dark.svg';
	public const string REPOSITORY_URL = 'https://github.com/DesarrolloAntonio/tripbook';
	public const string DOCUMENTATION_URL = self::REPOSITORY_URL . '#readme';
	/**
	 * Where users can support the project; null hides the Donate button. Once set, add it as
	 * `<donation>` to info.xml too (AppInfoTest checks that both agree).
	 */
	public const ?string DONATION_URL = null;

	/** @psalm-suppress PossiblyUnusedMethod */
	public function __construct() {
		parent::__construct(self::APP_ID);
	}

	public function register(IRegistrationContext $context): void {
		$context->registerConfigLexicon(ConfigLexicon::class);
		$context->registerDeclarativeSettings(AdminSettings::class);
		$context->registerDashboardWidget(PlannedPlacesWidget::class);
		$context->registerDashboardWidget(TripsWidget::class);
		$context->registerSearchProvider(PlaceSearchProvider::class);
		$context->registerSearchProvider(TripSearchProvider::class);
		$context->registerReferenceProvider(PlaceReferenceProvider::class);
		$context->registerReferenceProvider(TripReferenceProvider::class);
		$context->registerEventListener(RenderReferenceEvent::class, RenderReferenceListener::class);
		$context->registerCapability(Capabilities::class);
		$context->registerUserMigrator(TripbookMigrator::class);
		$context->registerEventListener(UserDeletedEvent::class, UserDeletedListener::class);
		$context->registerEventListener(TaskSuccessfulEvent::class, AutofillTaskListener::class);
		$context->registerEventListener(TaskFailedEvent::class, AutofillTaskListener::class);
	}

	public function boot(IBootContext $context): void {
	}
}
