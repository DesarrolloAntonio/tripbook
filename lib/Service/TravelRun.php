<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

/**
 * State of one TravelService::refreshAll() run: when it must stop calling the routing
 * service, and why it stopped.
 *
 * @internal
 */
final class TravelRun {
	public const string STOPPED_BY_FAILURES = 'failures';
	public const string STOPPED_BY_TIME = 'time';

	public bool $requested = false;
	public int $consecutiveFailures = 0;
	/** @var self::STOPPED_BY_*|null */
	public ?string $stoppedBy = null;

	public function __construct(
		public readonly int $deadline,
	) {
	}
}
