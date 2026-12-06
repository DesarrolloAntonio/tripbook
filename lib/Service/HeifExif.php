<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

/**
 * Finds the EXIF data of a HEIF file (HEIC, AVIF), the container phones write photos in: PHP's
 * exif extension only reads JPEG and TIFF.
 *
 * A HEIF file is a list of boxes (ISO/IEC 14496-12). Its `meta` box lists the items of the file
 * (`iinf`) and where their bytes are (`iloc`); the item of type "Exif" holds a TIFF block that
 * exif_read_data understands on its own.
 */
final class HeifExif {
	/** A meta box is a few kilobytes; anything far larger is not worth reading into memory. */
	private const int MAX_META_BYTES = 4 * 1024 * 1024;

	private const int MAX_EXIF_BYTES = 4 * 1024 * 1024;

	/** Top-level boxes before `meta`: a handful in practice. */
	private const int MAX_TOP_LEVEL_BOXES = 64;

	private const int BOX_HEADER_BYTES = 8;

	/** version (1 byte) and flags (3 bytes) of a "full box". */
	private const int FULL_BOX_HEADER_BYTES = 4;

	private const array TIFF_HEADERS = ["MM\x00\x2a", "II\x2a\x00"];

	/**
	 * @param resource $stream a seekable stream of the file; its position is moved
	 * @return ?string the TIFF block with the EXIF tags; null when the file is not a HEIF with readable EXIF data
	 */
	public static function tiff($stream): ?string {
		try {
			$meta = self::metaBox($stream);
			$children = iterator_to_array(self::boxes(substr($meta, self::FULL_BOX_HEADER_BYTES)), false);
			$itemId = self::exifItemId(self::firstOfType($children, 'iinf'));
			[$offset, $length] = self::itemLocation(self::firstOfType($children, 'iloc'), $itemId);
			$item = self::read($stream, $offset, min($length, self::MAX_EXIF_BYTES));
		} catch (\UnderflowException) {
			return null;
		}
		// The item starts with the offset of the TIFF header after these four bytes (past "Exif\0\0").
		$position = 0;
		$tiff = substr($item, 4 + self::uint($item, $position, 4));
		return in_array(substr($tiff, 0, 4), self::TIFF_HEADERS, true) ? $tiff : null;
	}

	/**
	 * @param resource $stream
	 * @throws \UnderflowException the file has no meta box of a sensible size
	 */
	private static function metaBox($stream): string {
		$offset = 0;
		for ($i = 0; $i < self::MAX_TOP_LEVEL_BOXES; $i++) {
			$header = self::read($stream, $offset, self::BOX_HEADER_BYTES);
			$position = 0;
			$size = self::uint($header, $position, 4);
			$type = substr($header, 4, 4);
			$headerBytes = self::BOX_HEADER_BYTES;
			if ($size === 1) {
				// A 64-bit size follows the type.
				$large = self::read($stream, $offset + self::BOX_HEADER_BYTES, 8);
				$position = 0;
				$size = self::uint($large, $position, 8);
				$headerBytes += 8;
			}
			// Size 0 is "to the end of the file": the last box, and not one worth reading whole.
			if ($size < $headerBytes) {
				break;
			}
			if ($type === 'meta') {
				if ($size - $headerBytes > self::MAX_META_BYTES) {
					break;
				}
				return self::read($stream, $offset + $headerBytes, $size - $headerBytes);
			}
			$offset += $size;
		}
		throw new \UnderflowException('No meta box');
	}

	/**
	 * The boxes that follow each other in $data, as [type, body].
	 *
	 * @return \Generator<int, array{string, string}>
	 * @throws \UnderflowException a box runs past the data
	 */
	private static function boxes(string $data): \Generator {
		$position = 0;
		while ($position + self::BOX_HEADER_BYTES <= strlen($data)) {
			$start = $position;
			$size = self::uint($data, $position, 4);
			$type = substr($data, $position, 4);
			if ($size < self::BOX_HEADER_BYTES || $start + $size > strlen($data)) {
				throw new \UnderflowException('Malformed box');
			}
			yield [$type, substr($data, $start + self::BOX_HEADER_BYTES, $size - self::BOX_HEADER_BYTES)];
			$position = $start + $size;
		}
	}

	/**
	 * @param list<array{string, string}> $boxes
	 * @throws \UnderflowException
	 */
	private static function firstOfType(array $boxes, string $type): string {
		foreach ($boxes as [$boxType, $body]) {
			if ($boxType === $type) {
				return $body;
			}
		}
		throw new \UnderflowException('No ' . $type . ' box');
	}

	/**
	 * The id of the item of type "Exif" in an item information box.
	 *
	 * @throws \UnderflowException there is none
	 */
	private static function exifItemId(string $iinf): int {
		$position = 0;
		$version = self::uint($iinf, $position, 1);
		$position = self::FULL_BOX_HEADER_BYTES;
		self::uint($iinf, $position, $version === 0 ? 2 : 4);
		foreach (self::boxes(substr($iinf, $position)) as [$type, $entry]) {
			if ($type !== 'infe') {
				continue;
			}
			$position = 0;
			$entryVersion = self::uint($entry, $position, 1);
			// Older versions of the entry have no item type.
			if ($entryVersion < 2) {
				continue;
			}
			$position = self::FULL_BOX_HEADER_BYTES;
			$itemId = self::uint($entry, $position, $entryVersion === 2 ? 2 : 4);
			// Skips the protection index.
			self::uint($entry, $position, 2);
			if (substr($entry, $position, 4) === 'Exif') {
				return $itemId;
			}
		}
		throw new \UnderflowException('No Exif item');
	}

	/**
	 * Where the bytes of an item are in the file, from an item location box.
	 *
	 * @return array{int, int} offset and length of the item's first extent
	 * @throws \UnderflowException the item is not listed, or not stored at a file offset
	 */
	private static function itemLocation(string $iloc, int $itemId): array {
		$position = 0;
		$version = self::uint($iloc, $position, 1);
		$position = self::FULL_BOX_HEADER_BYTES;
		$sizes = self::uint($iloc, $position, 1);
		$offsetSize = $sizes >> 4;
		$lengthSize = $sizes & 0x0f;
		$sizes = self::uint($iloc, $position, 1);
		$baseOffsetSize = $sizes >> 4;
		$indexSize = $version === 0 ? 0 : $sizes & 0x0f;
		$count = self::uint($iloc, $position, $version < 2 ? 2 : 4);
		for ($i = 0; $i < $count; $i++) {
			$id = self::uint($iloc, $position, $version < 2 ? 2 : 4);
			// 0: the offsets are positions in the file, which is how cameras store EXIF.
			$method = $version === 0 ? 0 : self::uint($iloc, $position, 2) & 0x0f;
			// Skips the data reference index.
			self::uint($iloc, $position, 2);
			$baseOffset = self::uint($iloc, $position, $baseOffsetSize);
			$extents = self::uint($iloc, $position, 2);
			$first = null;
			for ($extent = 0; $extent < $extents; $extent++) {
				self::uint($iloc, $position, $indexSize);
				$extentOffset = self::uint($iloc, $position, $offsetSize);
				$extentLength = self::uint($iloc, $position, $lengthSize);
				$first ??= [$baseOffset + $extentOffset, $extentLength];
			}
			if ($id === $itemId && $method === 0 && $first !== null) {
				return $first;
			}
		}
		throw new \UnderflowException('Item not located');
	}

	/**
	 * A big-endian unsigned integer of $bytes bytes (0 gives 0) at $position, which moves past it.
	 *
	 * @throws \UnderflowException the data ends before it
	 */
	private static function uint(string $data, int &$position, int $bytes): int {
		if ($position + $bytes > strlen($data)) {
			throw new \UnderflowException('Unexpected end of data');
		}
		$value = 0;
		for ($i = 0; $i < $bytes; $i++) {
			$value = ($value << 8) | ord($data[$position + $i]);
		}
		$position += $bytes;
		// A 64-bit value with its top bit set is negative here, and no real offset.
		return $value >= 0 ? $value : throw new \UnderflowException('Value out of range');
	}

	/**
	 * @param resource $stream
	 * @throws \UnderflowException the stream cannot seek there or ends before $length bytes
	 */
	private static function read($stream, int $offset, int $length): string {
		if ($length <= 0 || fseek($stream, $offset) !== 0) {
			throw new \UnderflowException('Cannot read at ' . $offset);
		}
		$data = '';
		while (strlen($data) < $length && !feof($stream)) {
			$chunk = fread($stream, $length - strlen($data));
			if ($chunk === false || $chunk === '') {
				break;
			}
			$data .= $chunk;
		}
		return strlen($data) === $length ? $data : throw new \UnderflowException('Unexpected end of file');
	}
}
