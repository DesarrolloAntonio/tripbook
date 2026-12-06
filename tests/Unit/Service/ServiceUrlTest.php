<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Unit\Service;

use OCA\Tripbook\Service\ServiceUrl;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;

final class ServiceUrlTest extends TestCase {
	private const string DEFAULT = 'https://router.example.org';

	private function configured(string $value): string {
		$config = $this->createStub(IAppConfig::class);
		$config->method('getValueString')->willReturn($value);
		return ServiceUrl::of($config, 'osrm_url', self::DEFAULT);
	}

	public function testIsWhatTheAdministratorSetWithoutSpacesAround(): void {
		$this->assertSame('http://osrm.lan:5000/base', $this->configured(' http://osrm.lan:5000/base '));
		$this->assertSame('HTTPS://osrm.example.org', $this->configured('HTTPS://osrm.example.org'));
	}

	public function testIsTheDefaultWhenNothingUsableIsSet(): void {
		foreach (['', '   ', 'osrm.example.org', 'ftp://osrm.example.org', 'https://', 'http:///route'] as $unusable) {
			$this->assertSame(self::DEFAULT, $this->configured($unusable), $unusable);
		}
	}
}
