<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Unit\Service;

use OCA\Tripbook\Exception\FileLocked;
use OCA\Tripbook\Exception\QuotaExceeded;
use OCA\Tripbook\Service\RestEntities;
use OCP\AppFramework\Http;
use PHPUnit\Framework\TestCase;

final class RestEntitiesTest extends TestCase {
	public function testAFullStorageIs507(): void {
		$this->assertSame(Http::STATUS_INSUFFICIENT_STORAGE, RestEntities::fileNotWritable(new QuotaExceeded())->getStatus());
	}

	public function testALockedFileIs423(): void {
		$this->assertSame(Http::STATUS_LOCKED, RestEntities::fileNotWritable(new FileLocked())->getStatus());
	}
}
