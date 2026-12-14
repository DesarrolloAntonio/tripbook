<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Integration\Controller;

use OCA\Tripbook\AppInfo\Application;
use OCA\Tripbook\ConfigLexicon;
use OCA\Tripbook\Settings\AdminSection;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IPreview;
use OCP\IUser;
use OCP\IUserManager;
use OCP\Server;
use OCP\Settings\DeclarativeSettingsTypes;
use OCP\Settings\IDeclarativeManager;
use PHPUnit\Framework\Attributes\DataProvider;

final class PageControllerTest extends OcsHttpTestCase {
	private const array CHANGED_KEYS = [ConfigLexicon::MAP_STYLE_URL, ConfigLexicon::AUTOFILL_ENABLED, ConfigLexicon::AUTOFILL_AI_ENABLED, ConfigLexicon::WIKIPEDIA_FALLBACK_LANG];

	private IAppConfig $config;
	/** @var array<string, mixed> what the instance had set before the test */
	private array $configBefore;

	protected function setUp(): void {
		parent::setUp();
		$this->config = Server::get(IAppConfig::class);
		$this->configBefore = array_intersect_key($this->config->getAllValues(Application::APP_ID), array_flip(self::CHANGED_KEYS));
	}

	/** The instance keeps the configuration it had: the tests may run on one that is in use. */
	protected function tearDown(): void {
		foreach (self::CHANGED_KEYS as $key) {
			$before = $this->configBefore[$key] ?? null;
			match (true) {
				is_bool($before) => $this->config->setValueBool(Application::APP_ID, $key, $before),
				is_string($before) => $this->config->setValueString(Application::APP_ID, $key, $before),
				default => $this->config->deleteKey(Application::APP_ID, $key),
			};
		}
		parent::tearDown();
	}

	/** @return list<array{string}> */
	public static function pagePaths(): array {
		return [
			['/apps/tripbook/'],
			['/apps/tripbook/map'],
			['/apps/tripbook/map/place/x'],
			['/apps/tripbook/map/place/x/edit'],
			['/apps/tripbook/place/x'],
			['/apps/tripbook/place/x/edit'],
			['/apps/tripbook/collection/x'],
			['/apps/tripbook/collection/x/place/y'],
			['/apps/tripbook/collection/x/place/y/edit'],
			['/apps/tripbook/trip/x'],
		];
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
			'searchAsYouType' => false,
			'donationUrl' => Application::DONATION_URL,
			'repositoryUrl' => Application::REPOSITORY_URL,
			'documentationUrl' => Application::DOCUMENTATION_URL,
			'version' => Server::get(IAppManager::class)->getAppVersion(Application::APP_ID),
			'photosEnabled' => $this->appEnabled('photos'),
			'heicPreviews' => Server::get(IPreview::class)->isMimeSupported('image/heic'),
			'immichConfigured' => false,
			'immichPublicUrl' => null,
		], $config);
	}

	private function appEnabled(string $appId): bool {
		return Server::get(IAppManager::class)->isEnabledForUser($appId, Server::get(IUserManager::class)->get($this->userId));
	}

	public function testSearchesAsYouTypeOnlyWithAGeocoderOfTheAdminsOwn(): void {
		$publicUrl = $this->config->getValueString(Application::APP_ID, ConfigLexicon::NOMINATIM_URL, ConfigLexicon::NOMINATIM_URL_DEFAULT);
		$this->config->setValueString(Application::APP_ID, ConfigLexicon::NOMINATIM_URL, 'https://nominatim.example.org');
		try {
			$config = $this->initialStateConfig($this->page('/apps/tripbook/')['body']);
		} finally {
			$this->config->setValueString(Application::APP_ID, ConfigLexicon::NOMINATIM_URL, $publicUrl);
		}

		$this->assertTrue($config['searchAsYouType']);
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
		$response = $this->asAdmin(fn (): array => $this->page('/settings/admin/tripbook'));

		$this->assertSame(200, $response['status']);
		$this->assertStringContainsString('declarative-settings', $response['body']);
	}

	public function testStringSettingIsSavedAsAString(): void {
		$this->asAdmin(fn () => $this->saveSetting(ConfigLexicon::WIKIPEDIA_FALLBACK_LANG, 'de'));

		$this->assertSame('de', $this->config->getValueString(Application::APP_ID, ConfigLexicon::WIKIPEDIA_FALLBACK_LANG));
	}

	public function testBooleanSettingIsSavedAsABoolean(): void {
		$this->asAdmin(fn () => $this->saveSetting(ConfigLexicon::AUTOFILL_ENABLED, false));
		$this->assertFalse($this->config->getValueBool(Application::APP_ID, ConfigLexicon::AUTOFILL_ENABLED, true));

		$this->asAdmin(fn () => $this->saveSetting(ConfigLexicon::AUTOFILL_AI_ENABLED, false));
		$this->assertFalse($this->config->getValueBool(Application::APP_ID, ConfigLexicon::AUTOFILL_AI_ENABLED, true));

		$this->asAdmin(fn () => $this->saveSetting(ConfigLexicon::AUTOFILL_ENABLED, true));
		$this->assertTrue($this->config->getValueBool(Application::APP_ID, ConfigLexicon::AUTOFILL_ENABLED));
	}

	public function testSavedSettingsAreShownInTheForm(): void {
		$this->config->setValueBool(Application::APP_ID, ConfigLexicon::AUTOFILL_ENABLED, false);
		$this->config->setValueString(Application::APP_ID, ConfigLexicon::MAP_STYLE_URL, 'https://maps.example.org/style.json');

		$forms = $this->asAdmin(fn (): array => $this->declarativeManager()
			->getFormsWithValues($this->user(), DeclarativeSettingsTypes::SECTION_TYPE_ADMIN, AdminSection::ID));

		$values = [];
		foreach ($forms[0]['fields'] as $field) {
			$values[$field['id']] = $field['value'];
		}
		$this->assertFalse($values[ConfigLexicon::AUTOFILL_ENABLED]);
		$this->assertSame('https://maps.example.org/style.json', $values[ConfigLexicon::MAP_STYLE_URL]);
	}

	private function declarativeManager(): IDeclarativeManager {
		$manager = Server::get(IDeclarativeManager::class);
		$manager->loadSchemas();
		return $manager;
	}

	private function saveSetting(string $key, string|bool $value): void {
		$this->declarativeManager()->setValue($this->user(), Application::APP_ID, Application::APP_ID, $key, $value);
	}

	private function user(): IUser {
		return Server::get(IUserManager::class)->get($this->userId) ?? $this->fail('the test user is missing');
	}

	/**
	 * @template T
	 * @param callable(): T $action
	 * @return T
	 */
	private function asAdmin(callable $action): mixed {
		$admins = Server::get(IGroupManager::class)->get('admin') ?? $this->fail('the admin group is missing');
		$admins->addUser($this->user());
		try {
			return $action();
		} finally {
			$admins->removeUser($this->user());
		}
	}

	/** @return array<string, mixed> */
	private function initialStateConfig(string $html): array {
		$this->assertSame(1, preg_match('/id="initial-state-tripbook-config"[^>]*value="([^"]+)"/', $html, $matches));
		/** @var array<string, mixed> */
		return json_decode(base64_decode($matches[1], true) ?: '', true, 512, JSON_THROW_ON_ERROR);
	}
}
