<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Unit;

use OCA\Tripbook\AppInfo\Application;
use PHPUnit\Framework\TestCase;

final class AppInfoTest extends TestCase {
	private function info(): \SimpleXMLElement {
		// Nextcloud's bootstrap disables the libxml external entity loader, which loading by file name needs.
		$xml = simplexml_load_string((string)file_get_contents(__DIR__ . '/../../appinfo/info.xml'));
		$this->assertInstanceOf(\SimpleXMLElement::class, $xml);
		return $xml;
	}

	public function testDonationUrlMatchesTheConstantTheAppShows(): void {
		$info = $this->info();
		$this->assertSame(Application::DONATION_URL, isset($info->donation) ? (string)$info->donation : null);
	}

	public function testRepositoryUrlMatchesTheBugTrackerOfTheApp(): void {
		$this->assertSame(Application::REPOSITORY_URL . '/issues', (string)$this->info()->bugs);
	}

	public function testNavigationEntryOpensThePageRoute(): void {
		$this->assertSame('tripbook.page.index', (string)$this->info()->navigations->navigation->route);
	}
}
