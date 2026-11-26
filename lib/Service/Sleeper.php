<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

/** Waiting and the clock, as a dependency so that tests neither sleep nor depend on time. */
class Sleeper {
	/** Unix time in seconds. */
	public function now(): int {
		return time();
	}

	public function pause(int $seconds): void {
		sleep(max(0, $seconds));
	}
}
