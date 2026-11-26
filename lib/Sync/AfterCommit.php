<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Sync;

use Psr\Log\LoggerInterface;

/**
 * Work that must only happen once the database changes are committed, typically filesystem
 * operations (never done inside a transaction), e.g. moving a deleted photo's file to the
 * trash bin.
 *
 * Shared per request (the DI container caches it). Code that writes inside a transaction
 * (cascades) defer()s tasks; whoever commits the OUTERMOST transaction calls run(), and
 * whoever rolls back calls discardSince() with the mark() taken before it began. EntityWriter
 * does both for its own transaction; callers that wrap EntityWriter in their own
 * transaction (PushService) do it for theirs. Tasks are best effort: a failure is logged and
 * the next task still runs.
 */
final class AfterCommit {
	/** @var list<\Closure(): void> */
	private array $tasks = [];

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly LoggerInterface $logger,
	) {
	}

	/** @param \Closure(): void $task */
	public function defer(\Closure $task): void {
		$this->tasks[] = $task;
	}

	/** Position to pass to discardSince() if the transaction begun after this call rolls back. */
	public function mark(): int {
		return count($this->tasks);
	}

	/** Forgets the tasks deferred after $mark (their transaction was rolled back). */
	public function discardSince(int $mark): void {
		$this->tasks = array_slice($this->tasks, 0, $mark);
	}

	/** Runs and forgets every pending task. Call only after the outermost commit. */
	public function run(): void {
		while ($this->tasks !== []) {
			$task = array_shift($this->tasks);
			try {
				$task();
			} catch (\Throwable $e) {
				$this->logger->warning('After-commit task failed: {message}', [
					'app' => 'tripbook',
					'message' => $e->getMessage(),
					'exception' => $e,
				]);
			}
		}
	}
}
