<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

use OCA\Tripbook\AppInfo\Application;
use OCA\Tripbook\Autofill\CommonsClient;
use OCA\Tripbook\ConfigLexicon;
use OCP\AppFramework\Http\ContentSecurityPolicy;
use OCP\IAppConfig;

/**
 * The content security policy of the web page: the browser may fetch the map style, tiles,
 * sprites and fonts from the hosts the admin configured (and nowhere else), and load the
 * Wikimedia Commons photos offered as suggestions.
 */
final class MapCsp {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly IAppConfig $config,
	) {
	}

	public function build(): ContentSecurityPolicy {
		$policy = new ContentSecurityPolicy();
		foreach ($this->mapHosts() as $host) {
			$policy->addAllowedConnectDomain($host);
			$policy->addAllowedImageDomain($host);
			$policy->addAllowedFontDomain($host);
		}
		$policy->addAllowedImageDomain(CommonsClient::IMAGE_HOST);
		$policy->addAllowedImageDomain(CommonsClient::THUMB_HOST);
		// MapLibre runs its rendering worker from a file of the app (dist/).
		$policy->addAllowedWorkerSrcDomain("'self'");
		return $policy;
	}

	/** @return list<string> */
	private function mapHosts(): array {
		$style = $this->config->getValueString(Application::APP_ID, ConfigLexicon::MAP_STYLE_URL, ConfigLexicon::MAP_STYLE_URL_DEFAULT);
		$extra = $this->config->getValueString(Application::APP_ID, ConfigLexicon::MAP_EXTRA_DOMAINS);

		$hosts = [];
		foreach ([$style, ...explode(' ', $extra)] as $entry) {
			$host = self::hostSource($entry);
			if ($host !== null) {
				$hosts[$host] = $host;
			}
		}
		return array_values($hosts);
	}

	/** "host[:port]" of a URL or bare host name; null when it holds no valid host. */
	private static function hostSource(string $entry): ?string {
		$parts = parse_url(str_contains($entry, '//') ? $entry : '//' . $entry);
		$host = is_array($parts) ? ($parts['host'] ?? '') : '';
		if (filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) === false) {
			return null;
		}
		return isset($parts['port']) ? $host . ':' . $parts['port'] : $host;
	}
}
