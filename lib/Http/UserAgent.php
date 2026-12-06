<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Http;

use OCA\Tripbook\AppInfo\Application;
use OCP\App\IAppManager;

/**
 * How the app introduces itself to external services. The policies of Wikimedia and OSM ask for
 * the name of the application and a way to reach who makes it: the repository, where issues
 * are read.
 */
final class UserAgent {
	public static function of(IAppManager $apps): string {
		return sprintf('Tripbook-Nextcloud-App/%s (+%s)', $apps->getAppVersion(Application::APP_ID), Application::REPOSITORY_URL);
	}
}
