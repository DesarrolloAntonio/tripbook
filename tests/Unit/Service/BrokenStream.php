<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Unit\Service;

/** A stream wrapper whose reads always fail, like a connection dropped mid-body. */
final class BrokenStream {
	public const string PROTOCOL = 'tripbook-broken';

	/** @var resource|null set by PHP */
	public $context;

	public function stream_open(string $path, string $mode, int $options, ?string &$openedPath): bool {
		return true;
	}

	/** @return string|false */
	public function stream_read(int $count): string|false {
		return false;
	}

	public function stream_eof(): bool {
		return false;
	}
}
