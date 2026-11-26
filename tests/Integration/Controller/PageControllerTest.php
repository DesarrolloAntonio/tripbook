<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Integration\Controller;

use OCA\Tripbook\AppInfo\Application;
use OCA\Tripbook\ConfigLexicon;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUserManager;
use OCP\Server;
use PHPUnit\Framework\Attributes\DataProvider;

final class PageControllerTest extends OcsHttpTestCase {
	private IAppConfig $config;

	protected function setUp(): void {
		parent::setUp();
		$this->config = Server::get(IAppConfig::class);
	}

	protected function tearDown(): void {
		$this->config->deleteKey(Application::APP_ID, ConfigLexicon::MAP_STYLE_URL);
		parent::tearDown();
	}

	/** @return list<array{string}> */
	public static function pagePaths(): array {
		return [['/apps/tripbook/'], ['/apps/tripbook/map'], ['/apps/tripbook/place/x'], ['/apps/tripbook/collection/x']];
	}

	#[DataProvider('pagePaths')]
	public function testEveryPageRouteRendersTheSameApp(string $path): void {
		$response = $this->page($path);

		$this->assertSame(200, $response['status']);
		$this->assertStringContainsString('id="content"', $response['body']);
		$this->assertStringContainsString('id="initial-state-tripbook-config"', $response['body']);
	}

	public function testInitialStateDescribesTheUsersConfig(): void {
		$config = $this->initialStateConfig($this->page('/apps/tripbook/')['body']);

		$this->assertSame([
			'mapStyleUrl' => ConfigLexicon::MAP_STYLE_URL_DEFAULT,
			'autofillEnabled' => true,
			'aiAvailable' => false,
			'homeSet' => false,
			'donationUrl' => Application::DONATION_URL,
		], $config);
	}

	public function testHomeSetOnceTheUserChoseAHome(): void {
		$this->request('PUT', '/settings', ['home' => ['lat' => 40.4, 'lon' => -3.7, 'label' => 'Home']]);

		$config = $this->initialStateConfig($this->page('/apps/tripbook/')['body']);

		$this->assertTrue($config['homeSet']);
	}

	public function testContentSecurityPolicyAllowsTheMapStyleHost(): void {
		$this->config->setValueString(Application::APP_ID, ConfigLexicon::MAP_STYLE_URL, 'https://maps.example.org/style.json');

		$policy = $this->page('/apps/tripbook/map')['headers']['content-security-policy'] ?? '';

		$this->assertStringContainsString('connect-src', $policy);
		$this->assertStringContainsString('maps.example.org', $policy);
		$this->assertStringContainsString('worker-src', $policy);
	}

	public function testAdminSettingsSectionRenders(): void {
		$groups = Server::get(IGroupManager::class);
		$admins = $groups->get('admin') ?? $this->fail('the admin group is missing');
		$user = Server::get(IUserManager::class)->get($this->userId) ?? $this->fail('the test user is missing');
		$admins->addUser($user);

		try {
			$response = $this->page('/settings/admin/tripbook');
		} finally {
			$admins->removeUser($user);
		}

		$this->assertSame(200, $response['status']);
		$this->assertStringContainsString('declarative-settings', $response['body']);
	}

	/** @return array<string, mixed> */
	private function initialStateConfig(string $html): array {
		$this->assertSame(1, preg_match('/id="initial-state-tripbook-config"[^>]*value="([^"]+)"/', $html, $matches));
		/** @var array<string, mixed> */
		return json_decode(base64_decode($matches[1], true) ?: '', true, 512, JSON_THROW_ON_ERROR);
	}
}
