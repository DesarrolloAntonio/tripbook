<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

const PHOTO_WIDTH = 480;
const PHOTO_HEIGHT = 320;

/** A PNG of a vertical gradient, made with zlib only so that the script needs no image library. */
function gradientPng(int $hue): string {
	// Every scanline starts with its filter type 0 (none).
	$rows = '';
	for ($y = 0; $y < PHOTO_HEIGHT; $y++) {
		$lightness = 0.35 + 0.35 * $y / PHOTO_HEIGHT;
		[$red, $green, $blue] = hslToRgb($hue, 0.55, $lightness);
		$rows .= "\0" . str_repeat(chr($red) . chr($green) . chr($blue), PHOTO_WIDTH);
	}
	$header = pack('NNCCCCC', PHOTO_WIDTH, PHOTO_HEIGHT, 8, 2, 0, 0, 0);
	return "\x89PNG\r\n\x1a\n" . pngChunk('IHDR', $header) . pngChunk('IDAT', gzcompress($rows)) . pngChunk('IEND', '');
}

function pngChunk(string $type, string $data): string {
	return pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
}

/** @return array{int, int, int} */
function hslToRgb(int $hue, float $saturation, float $lightness): array {
	$chroma = (1 - abs(2 * $lightness - 1)) * $saturation;
	$channel = static function (int $offset) use ($hue, $lightness, $chroma): int {
		$k = fmod($offset + $hue / 30, 12);
		return (int)round(255 * ($lightness - $chroma / 2 * max(-1, min($k - 3, 9 - $k, 1))));
	};
	return [$channel(0), $channel(8), $channel(4)];
}

/** The hue of a place's photos: the same place always looks the same. */
function hueOf(string $name, int $step): int {
	return (crc32($name) + $step) % 360;
}
