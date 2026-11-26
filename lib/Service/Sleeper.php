<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Viajes contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Viajes\Service;

/** Waiting, as a dependency so that tests do not really sleep. */
class Sleeper {
	public function pause(int $seconds): void {
		sleep(max(0, $seconds));
	}
}
