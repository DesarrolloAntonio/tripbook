<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

use OCA\Tripbook\Exception\TooLarge;
use OCA\Tripbook\Exception\UnreadableStream;

/**
 * Size-limited copies of streams whose length nobody vouches for (request bodies, downloads).
 */
final class BoundedStream {
	/**
	 * Copies $source into a temporary stream, reading at most one byte over the limit: a
	 * declared length (Content-Length) is not trusted.
	 *
	 * @param resource $source
	 * @return resource the copy, rewound; the caller closes it
	 * @throws TooLarge when $source has more than $maxBytes
	 * @throws UnreadableStream when $source cannot be read to its end
	 */
	public static function copy($source, int $maxBytes) {
		$copy = fopen('php://temp', 'w+b');
		if ($copy === false) {
			throw new \RuntimeException('Could not open a temporary stream');
		}
		$size = stream_copy_to_stream($source, $copy, $maxBytes + 1);
		if ($size === false) {
			fclose($copy);
			throw new UnreadableStream('Could not copy the stream');
		}
		if ($size > $maxBytes) {
			fclose($copy);
			throw new TooLarge('More than ' . $maxBytes . ' bytes');
		}
		rewind($copy);
		return $copy;
	}

	/** @param resource $stream */
	public static function size($stream): int {
		$stat = fstat($stream);
		return $stat === false ? 0 : $stat['size'];
	}
}
