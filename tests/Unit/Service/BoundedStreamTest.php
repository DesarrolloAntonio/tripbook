<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Unit\Service;

use OCA\Tripbook\Exception\TooLarge;
use OCA\Tripbook\Exception\UnreadableStream;
use OCA\Tripbook\Service\BoundedStream;
use PHPUnit\Framework\TestCase;

final class BoundedStreamTest extends TestCase {
	public function testCopiesAndRewinds(): void {
		$source = fopen('php://memory', 'r+b');
		$this->assertIsResource($source);
		fwrite($source, 'abc');
		rewind($source);

		$copy = BoundedStream::copy($source, 3);

		$this->assertSame('abc', stream_get_contents($copy));
		$this->assertSame(3, BoundedStream::size($copy));
	}

	public function testRefusesMoreThanTheLimit(): void {
		$source = fopen('php://memory', 'r+b');
		$this->assertIsResource($source);
		fwrite($source, 'abcd');
		rewind($source);

		$this->expectException(TooLarge::class);
		BoundedStream::copy($source, 3);
	}

	public function testAStreamThatCannotBeReadIsReported(): void {
		stream_wrapper_register(BrokenStream::PROTOCOL, BrokenStream::class);
		try {
			$source = fopen(BrokenStream::PROTOCOL . '://body', 'rb');
			$this->assertIsResource($source);

			$this->expectException(UnreadableStream::class);
			BoundedStream::copy($source, 10);
		} finally {
			stream_wrapper_unregister(BrokenStream::PROTOCOL);
		}
	}
}
