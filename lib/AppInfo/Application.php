<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Viajes contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Viajes\AppInfo;

use OCA\Viajes\Capabilities;
use OCA\Viajes\ConfigLexicon;
use OCA\Viajes\Listener\UserDeletedListener;
use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\User\Events\UserDeletedEvent;

/**
 * @psalm-suppress UnusedClass
 */
class Application extends App implements IBootstrap {
	public const string APP_ID = 'viajes';

	/** @psalm-suppress PossiblyUnusedMethod */
	public function __construct() {
		parent::__construct(self::APP_ID);
	}

	public function register(IRegistrationContext $context): void {
		$context->registerConfigLexicon(ConfigLexicon::class);
		$context->registerCapability(Capabilities::class);
		$context->registerEventListener(UserDeletedEvent::class, UserDeletedListener::class);
	}

	public function boot(IBootContext $context): void {
	}
}
