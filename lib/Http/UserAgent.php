<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Http;

use OCA\Tripbook\AppInfo\Application;
use OCP\App\IAppManager;

/**
 * How the app introduces itself to external services (Wikimedia and OSM policies ask for it).
 */
final class UserAgent {
	public static function of(IAppManager $apps): string {
		return 'Tripbook-Nextcloud-App/' . $apps->getAppVersion(Application::APP_ID);
	}
}
