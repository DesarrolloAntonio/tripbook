<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

use OCA\Tripbook\AppInfo\Application;
use OCP\IAppConfig;

/**
 * The URL of a service that the administrator can point elsewhere.
 */
final class ServiceUrl {
	/**
	 * @return string what is configured for $key, without spaces around it; $default when that
	 *                is empty or no http(s) URL, so that a slip in the settings (or in `occ
	 *                config:app:set`) does not leave the app without the service
	 */
	public static function of(IAppConfig $config, string $key, string $default): string {
		$configured = trim($config->getValueString(Application::APP_ID, $key, $default));
		return self::isHttpUrl($configured) ? $configured : $default;
	}

	/**
	 * Optional service URL: null when empty or not a valid http(s) URL.
	 */
	public static function optional(IAppConfig $config, string $key): ?string {
		$configured = trim($config->getValueString(Application::APP_ID, $key, ''));
		return self::isHttpUrl($configured) ? rtrim($configured, '/') : null;
	}

	private static function isHttpUrl(string $url): bool {
		$parts = parse_url($url);
		return is_array($parts)
			&& in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
			&& ($parts['host'] ?? '') !== '';
	}
}
