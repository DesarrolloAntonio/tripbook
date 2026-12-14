<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Settings;

use OCA\Tripbook\AppInfo\Application;
use OCA\Tripbook\ConfigLexicon;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\IUser;
use OCP\Settings\DeclarativeSettingsTypes;
use OCP\Settings\IDeclarativeSettingsForm;
use OCP\Settings\IDeclarativeSettingsFormWithHandlers;

/**
 * The "Tripbook" section of the administration settings. Each field is the app config key of
 * the same name (see ConfigLexicon). The form stores values itself because the framework's
 * internal storage writes everything as a string, which the lexicon rejects for boolean keys.
 *
 * @psalm-import-type DeclarativeSettingsFormSchemaWithoutValues from IDeclarativeSettingsForm
 * @psalm-import-type DeclarativeSettingsFormField from IDeclarativeSettingsForm
 *
 * @psalm-suppress UnusedClass registered in Application
 */
final class AdminSettings implements IDeclarativeSettingsFormWithHandlers {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly IL10N $l10n,
		private readonly IAppConfig $config,
	) {
	}

	/** @return DeclarativeSettingsFormSchemaWithoutValues */
	#[\Override]
	public function getSchema(): array {
		return [
			'id' => Application::APP_ID,
			'priority' => 50,
			'section_type' => DeclarativeSettingsTypes::SECTION_TYPE_ADMIN,
			'section_id' => AdminSection::ID,
			'storage_type' => DeclarativeSettingsTypes::STORAGE_TYPE_EXTERNAL,
			'title' => $this->l10n->t('Tripbook'),
			'description' => $this->l10n->t('Map, travel time and place autofill services used by the Tripbook web interface.'),
			'fields' => [
				$this->urlField(
					ConfigLexicon::MAP_STYLE_URL,
					$this->l10n->t('Map style URL'),
					$this->l10n->t('MapLibre style document of the map. Users\' browsers fetch it and the tiles it references directly.'),
					ConfigLexicon::MAP_STYLE_URL_DEFAULT,
				),
				$this->textField(
					ConfigLexicon::MAP_EXTRA_DOMAINS,
					$this->l10n->t('Additional map hosts'),
					$this->l10n->t('Space-separated hosts the map may also load tiles, sprites and fonts from, if they differ from the style URL\'s host.'),
					'',
				),
				$this->urlField(
					ConfigLexicon::OSRM_URL,
					$this->l10n->t('OSRM routing service URL'),
					$this->l10n->t('Used by the server to compute travel times. Self-hosting is recommended for privacy.'),
					ConfigLexicon::OSRM_URL_DEFAULT,
				),
				$this->urlField(
					ConfigLexicon::OSRM_FOOT_URL,
					$this->l10n->t('OSRM walking routing service URL'),
					$this->l10n->t('Used by the server for walking routes between nearby trip stops. Self-hosting is recommended for privacy.'),
					ConfigLexicon::OSRM_FOOT_URL_DEFAULT,
				),
				$this->urlField(
					ConfigLexicon::NOMINATIM_URL,
					$this->l10n->t('Nominatim geocoding service URL'),
					$this->l10n->t('Used by the server to look up places by name. Self-hosting is recommended for privacy.'),
					ConfigLexicon::NOMINATIM_URL_DEFAULT,
				),
				$this->checkboxField(
					ConfigLexicon::AUTOFILL_ENABLED,
					$this->l10n->t('Place autofill'),
					$this->l10n->t('Let users fill in a new place from its name, using Wikipedia, Wikimedia Commons and geocoding.'),
				),
				$this->checkboxField(
					ConfigLexicon::AUTOFILL_AI_ENABLED,
					$this->l10n->t('Draft descriptions with AI'),
					$this->l10n->t('Let the autofill draft a description with this server\'s text generation provider, when one is installed.'),
				),
				$this->textField(
					ConfigLexicon::WIKIPEDIA_FALLBACK_LANG,
					$this->l10n->t('Wikipedia fallback language'),
					$this->l10n->t('Language code (for example "en") of the Wikipedia edition used when there is no article in the user\'s language.'),
					ConfigLexicon::WIKIPEDIA_FALLBACK_LANG_DEFAULT,
				),
				$this->urlField(
					ConfigLexicon::IMMICH_URL,
					$this->l10n->t('Immich server URL'),
					$this->l10n->t('Optional base URL of your Immich instance reachable from Nextcloud (for example http://192.168.1.50:2283 or https://immich.example.com). Users can then connect their own API key to import trips without copying photos.'),
					'',
				),
				$this->urlField(
					ConfigLexicon::IMMICH_PUBLIC_URL,
					$this->l10n->t('Immich public URL'),
					$this->l10n->t('Optional browser-reachable Immich URL used for "Open in Immich" links in the photo viewer. Leave empty to hide the link.'),
					'',
				),
			],
		];
	}

	#[\Override]
	public function getValue(string $fieldId, IUser $user): string|bool {
		$field = $this->fieldById($fieldId);
		return $field['type'] === DeclarativeSettingsTypes::CHECKBOX
			? $this->config->getValueBool(Application::APP_ID, $fieldId, (bool)$field['default'])
			: $this->config->getValueString(Application::APP_ID, $fieldId, (string)$field['default']);
	}

	#[\Override]
	public function setValue(string $fieldId, mixed $value, IUser $user): void {
		if ($this->fieldById($fieldId)['type'] === DeclarativeSettingsTypes::CHECKBOX) {
			$this->config->setValueBool(Application::APP_ID, $fieldId, filter_var($value, FILTER_VALIDATE_BOOLEAN));
			return;
		}
		$text = trim((string)$value);
		if ($text === '') {
			// An emptied field means the default again, not a service without address.
			$this->config->deleteKey(Application::APP_ID, $fieldId);
		} else {
			$this->config->setValueString(Application::APP_ID, $fieldId, $text);
		}
	}

	/** @return DeclarativeSettingsFormField */
	private function fieldById(string $fieldId): array {
		foreach ($this->getSchema()['fields'] as $field) {
			if ($field['id'] === $fieldId) {
				return $field;
			}
		}
		throw new \InvalidArgumentException('Unknown Tripbook setting ' . $fieldId);
	}

	/** @return DeclarativeSettingsFormField */
	private function textField(string $key, string $title, string $description, string $default): array {
		return self::field($key, $title, $description, DeclarativeSettingsTypes::TEXT, $default);
	}

	/** @return DeclarativeSettingsFormField */
	private function urlField(string $key, string $title, string $description, string $default): array {
		return self::field($key, $title, $description, DeclarativeSettingsTypes::URL, $default);
	}

	/** @return DeclarativeSettingsFormField */
	private function checkboxField(string $key, string $title, string $description): array {
		return self::field($key, $title, $description, DeclarativeSettingsTypes::CHECKBOX, true);
	}

	/**
	 * @param 'text'|'url'|'checkbox' $type
	 * @return DeclarativeSettingsFormField
	 */
	private static function field(string $key, string $title, string $description, string $type, string|bool $default): array {
		return ['id' => $key, 'title' => $title, 'description' => $description, 'type' => $type, 'default' => $default];
	}
}
