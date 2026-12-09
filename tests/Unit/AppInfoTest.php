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

	public function testRepositoryLinksShareTheBaseOfTheRepositoryUrl(): void {
		$info = $this->info();
		$this->assertSame(Application::REPOSITORY_URL, (string)$info->website);
		$this->assertSame(Application::REPOSITORY_URL . '.git', (string)$info->repository);

		// Pinned to the release's tag: the store shows a release with the screenshots of its own version.
		$rawBase = str_replace('https://github.com/', 'https://raw.githubusercontent.com/', Application::REPOSITORY_URL) . '/v' . $info->version . '/docs/screenshots/';
		$this->assertNotEmpty($info->screenshot);
		foreach ($info->screenshot as $screenshot) {
			$this->assertStringStartsWith($rawBase, (string)$screenshot);
		}
	}

	public function testNavigationEntryOpensThePageRoute(): void {
		$this->assertSame('tripbook.page.index', (string)$this->info()->navigations->navigation->route);
	}

	public function testAppStoreCategoriesIncludeOrganizationMultimediaAndDashboard(): void {
		$categories = [];
		foreach ($this->info()->category as $category) {
			$categories[] = (string)$category;
		}
		$this->assertSame(['organization', 'multimedia', 'dashboard'], $categories);
	}

	public function testAppIconsAreRecognisedAsSvgByNextcloudTheming(): void {
		// Nextcloud's Theming IconBuilder detects SVGs via mime_content_type() or a leading "<svg"/"<?xml".
		foreach (['app.svg', 'app-dark.svg'] as $icon) {
			$path = __DIR__ . '/../../img/' . $icon;
			$content = (string)file_get_contents($path);
			$this->assertSame('image/svg+xml', mime_content_type($path), $icon);
			$this->assertTrue(str_starts_with($content, '<?xml') || str_starts_with($content, '<svg'), $icon);
			$this->assertStringContainsString('width="24"', $content, $icon);
			$this->assertStringContainsString('height="24"', $content, $icon);
		}
	}
}
