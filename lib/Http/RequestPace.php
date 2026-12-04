<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Http;

use OCA\Tripbook\Service\Sleeper;
use OCP\Security\RateLimiting\ILimiter;
use OCP\Security\RateLimiting\IRateLimitExceededException;

/**
 * One request a second, for all users together, to a public service that asks for no more.
 * The per-user limits of the controllers cannot promise that: every user has a limit of their own.
 */
class RequestPace {
	public const int MAX_WAIT_SECONDS = 3;

	/** The limiter counts per network address: one address makes the count that of the instance. */
	private const string INSTANCE = '127.0.0.1';

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly ILimiter $limiter,
		private readonly Sleeper $sleeper,
	) {
	}

	/** Waits for the turn of this instance to ask `$service`; false when it did not come in time. */
	public function takeTurn(string $service): bool {
		for ($waited = 0; !$this->isFree($service); $waited++) {
			if ($waited === self::MAX_WAIT_SECONDS) {
				return false;
			}
			$this->sleeper->pause(1);
		}
		return true;
	}

	private function isFree(string $service): bool {
		try {
			$this->limiter->registerAnonRequest('tripbook-' . $service, 1, 1, self::INSTANCE);
			return true;
		} catch (IRateLimitExceededException) {
			return false;
		}
	}
}
