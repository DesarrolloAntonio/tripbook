<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Unit\Settings;

use OCA\Tripbook\ConfigLexicon;
use OCA\Tripbook\Settings\AdminSettings;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\Settings\DeclarativeSettingsTypes;
use PHPUnit\Framework\TestCase;

final class AdminSettingsTest extends TestCase {
	/** @return array<string, mixed> */
	private function schema(): array {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		return (new AdminSettings($l10n, $this->createMock(IAppConfig::class)))->getSchema();
	}

	/** @return array<string, array<string, mixed>> the form's fields by id */
	private function fields(): array {
		$fields = [];
		/** @var array<string, mixed> $field */
		foreach ($this->schema()['fields'] as $field) {
			$fields[(string)$field['id']] = $field;
		}
		return $fields;
	}

	public function testFormIsAnAdminSectionStoredByTheForm(): void {
		$schema = $this->schema();

		$this->assertSame('tripbook', $schema['id']);
		$this->assertSame(DeclarativeSettingsTypes::SECTION_TYPE_ADMIN, $schema['section_type']);
		$this->assertSame(DeclarativeSettingsTypes::STORAGE_TYPE_EXTERNAL, $schema['storage_type']);
	}

	public function testFormOffersTheConfiguredServicesAndSwitches(): void {
		$this->assertEqualsCanonicalizing(
			[
				ConfigLexicon::MAP_STYLE_URL,
				ConfigLexicon::MAP_EXTRA_DOMAINS,
				ConfigLexicon::OSRM_URL,
				ConfigLexicon::NOMINATIM_URL,
				ConfigLexicon::AUTOFILL_ENABLED,
				ConfigLexicon::AUTOFILL_AI_ENABLED,
				ConfigLexicon::WIKIPEDIA_FALLBACK_LANG,
			],
			array_keys($this->fields()),
		);
	}

	public function testFieldDefaultsAreTheLexiconDefaults(): void {
		$fields = $this->fields();

		$this->assertSame(ConfigLexicon::MAP_STYLE_URL_DEFAULT, $fields[ConfigLexicon::MAP_STYLE_URL]['default']);
		$this->assertSame(ConfigLexicon::OSRM_URL_DEFAULT, $fields[ConfigLexicon::OSRM_URL]['default']);
		$this->assertSame(ConfigLexicon::NOMINATIM_URL_DEFAULT, $fields[ConfigLexicon::NOMINATIM_URL]['default']);
		$this->assertTrue($fields[ConfigLexicon::AUTOFILL_ENABLED]['default']);
		$this->assertTrue($fields[ConfigLexicon::AUTOFILL_AI_ENABLED]['default']);
		$this->assertSame(ConfigLexicon::WIKIPEDIA_FALLBACK_LANG_DEFAULT, $fields[ConfigLexicon::WIKIPEDIA_FALLBACK_LANG]['default']);
	}

	public function testEveryFieldHasATitleAndADescription(): void {
		foreach ($this->fields() as $id => $field) {
			$this->assertNotSame('', $field['title'], $id);
			$this->assertNotSame('', $field['description'] ?? '', $id);
		}
	}
}
