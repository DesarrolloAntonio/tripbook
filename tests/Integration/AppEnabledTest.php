<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Integration;

use OCA\Tripbook\AppInfo\Application;
use OCP\App\IAppManager;
use OCP\Server;
use PHPUnit\Framework\TestCase;

final class AppEnabledTest extends TestCase {
	public function testAppIsEnabled(): void {
		$this->assertTrue(Server::get(IAppManager::class)->isEnabledForUser(Application::APP_ID));
	}
}
