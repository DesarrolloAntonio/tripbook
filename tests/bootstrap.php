<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Viajes contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

// The Nextcloud server checkout used for tests. scripts/dev-setup.sh installs it
// in ~/nc35; set NEXTCLOUD_ROOT to use another location. An env var is used
// instead of a relative path because PHP resolves the apps/viajes symlink.
$nextcloudRoot = getenv('NEXTCLOUD_ROOT') ?: (getenv('HOME') . '/nc35');
if (!is_file($nextcloudRoot . '/tests/bootstrap.php')) {
	throw new RuntimeException('Nextcloud server not found in ' . $nextcloudRoot . ' (run scripts/dev-setup.sh or set NEXTCLOUD_ROOT)');
}

require_once $nextcloudRoot . '/tests/bootstrap.php';
require_once __DIR__ . '/../vendor/autoload.php';

\OC_App::loadApp(OCA\Viajes\AppInfo\Application::APP_ID);
OC_Hook::clear();
