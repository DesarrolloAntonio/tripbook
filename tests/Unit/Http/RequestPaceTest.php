<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Unit\Http;

use OCA\Tripbook\Http\RequestPace;
use OCA\Tripbook\Service\Sleeper;
use OCP\Security\RateLimiting\ILimiter;
use OCP\Security\RateLimiting\IRateLimitExceededException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class RequestPaceTest extends TestCase {
	private ILimiter&MockObject $limiter;
	private Sleeper&MockObject $sleeper;
	private RequestPace $pace;

	protected function setUp(): void {
		$this->limiter = $this->createMock(ILimiter::class);
		$this->sleeper = $this->createMock(Sleeper::class);
		$this->pace = new RequestPace($this->limiter, $this->sleeper);
	}

	public function testTakesAFreeTurnAtOnce(): void {
		$this->sleeper->expects($this->never())->method('pause');

		$this->assertTrue($this->pace->takeTurn('geocoder'));
	}

	public function testAllowsOneRequestASecondForTheWholeInstance(): void {
		$this->limiter->expects($this->once())->method('registerAnonRequest')
			->with('tripbook-geocoder', 1, 1, $this->anything());

		$this->pace->takeTurn('geocoder');
	}

	public function testWaitsASecondWhenAnotherRequestHasTheTurn(): void {
		$taken = true;
		$this->limiter->method('registerAnonRequest')->willReturnCallback(function () use (&$taken): void {
			if ($taken) {
				$taken = false;
				throw self::limitReached();
			}
		});
		$this->sleeper->expects($this->once())->method('pause')->with(1);

		$this->assertTrue($this->pace->takeTurn('geocoder'));
	}

	public function testGivesUpWhenTheTurnDoesNotComeInTime(): void {
		$this->limiter->method('registerAnonRequest')->willThrowException(self::limitReached());
		$this->sleeper->expects($this->exactly(RequestPace::MAX_WAIT_SECONDS))->method('pause');

		$this->assertFalse($this->pace->takeTurn('geocoder'));
	}

	private static function limitReached(): \Exception {
		return new class() extends \RuntimeException implements IRateLimitExceededException {
		};
	}
}
