<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

use OCA\Tripbook\AppInfo\Application;
use OCP\Util;

Util::addScript(Application::APP_ID, 'tripbook-public');
Util::addStyle(Application::APP_ID, 'tripbook-public');
?>

<div id="tripbook-public"></div>
