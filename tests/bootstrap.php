<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

// The Nextcloud server checkout used for tests. scripts/dev-setup.sh installs it
// in ~/nc35; set NEXTCLOUD_ROOT to use another location. An env var is used
// instead of a relative path because PHP resolves the apps/tripbook symlink.
function nextcloudRoot(): string {
	return getenv('NEXTCLOUD_ROOT') ?: (getenv('HOME') . '/nc35');
}

$nextcloudRoot = nextcloudRoot();
if (!is_file($nextcloudRoot . '/tests/bootstrap.php')) {
	throw new RuntimeException('Nextcloud server not found in ' . $nextcloudRoot . ' (run scripts/dev-setup.sh or set NEXTCLOUD_ROOT)');
}

// The server bootstrap would load every app directory, including disabled apps whose
// tables do not exist (files_external), which breaks filesystem setup. Load only the
// enabled apps (files_trashbin among them, used by the photo tests).
putenv('TEST_DONT_LOAD_APPS=1');
require_once $nextcloudRoot . '/tests/bootstrap.php';
require_once __DIR__ . '/../vendor/autoload.php';

\OCP\Server::get(\OCP\App\IAppManager::class)->loadApps();
\OC_App::loadApp(OCA\Tripbook\AppInfo\Application::APP_ID);
OC_Hook::clear();
