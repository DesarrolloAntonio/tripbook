<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

use OCP\Files\File;
use OCP\FilesMetadata\Exceptions\FilesMetadataNotFoundException;
use OCP\FilesMetadata\IFilesMetadataManager;
use OCP\FilesMetadata\Model\IFilesMetadata;

/**
 * When and where a photo was taken.
 *
 * Nextcloud's file metadata comes first (the Photos app extracts it on upload); files it has
 * no metadata for (Photos not installed, files from before it) are read directly (EXIF).
 * When a photo has no capture date from the camera (or Nextcloud fell back to the file's
 * modification time), `takenAt` stays null so it lands in "Undated" instead of inventing a
 * trip day from the upload timestamp. Times are the camera's local time.
 *
 * @psalm-type Facts = array{takenAt: ?string, latitude: ?float, longitude: ?float}
 */
final class PhotoFacts {
	public const string TIME_FORMAT = 'Y-m-d\TH:i:s';

	private const string DATE_KEY = 'photos-original_date_time';
	private const string GPS_KEY = 'photos-gps';
	private const string EXIF_TIME_FORMAT = 'Y:m:d H:i:s';

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly IFilesMetadataManager $metadata,
	) {
	}

	/** @return Facts */
	public function of(File $file): array {
		$stored = $this->stored($file);
		$hasDate = false;
		$hasGps = false;
		$takenAt = null;
		$position = null;
		$suspectMtimeFallback = false;
		if ($stored !== null) {
			$hasDate = $stored->hasKey(self::DATE_KEY);
			$hasGps = $stored->hasKey(self::GPS_KEY);
			if ($hasDate) {
				$storedTime = $stored->getInt(self::DATE_KEY);
				$suspectMtimeFallback = abs($storedTime - $file->getMTime()) <= 2;
				$takenAt = gmdate(self::TIME_FORMAT, $storedTime);
			}
			$position = $hasGps ? self::position($stored->getArray(self::GPS_KEY)) : null;
		}

		if (!$hasDate || !$hasGps || $suspectMtimeFallback) {
			$exif = self::exif($file);
			$exifTime = self::exifTime($exif);
			if (!$hasDate || $suspectMtimeFallback) {
				$takenAt = $exifTime ?? self::timeFromFilename($file->getName());
			}
			$position = $hasGps ? $position : self::exifPosition($exif);
		}

		return ['takenAt' => $takenAt, 'latitude' => $position[0] ?? null, 'longitude' => $position[1] ?? null];
	}

	/** Nextcloud's metadata of the file, null when it has none. */
	private function stored(File $file): ?IFilesMetadata {
		try {
			return $this->metadata->getMetadataForNode($file);
		} catch (FilesMetadataNotFoundException) {
			return null;
		}
	}

	/**
	 * @param array<array-key, mixed> $gps
	 * @return array{float, float}|null
	 */
	private static function position(array $gps): ?array {
		$latitude = $gps['latitude'] ?? null;
		$longitude = $gps['longitude'] ?? null;
		if (!is_numeric($latitude) || !is_numeric($longitude)) {
			return null;
		}
		$latitude = (float)$latitude;
		$longitude = (float)$longitude;
		// 0,0 is what a GPS without a fix writes.
		$valid = abs($latitude) <= 90 && abs($longitude) <= 180 && ($latitude !== 0.0 || $longitude !== 0.0);
		return $valid ? [$latitude, $longitude] : null;
	}

	/**
	 * @return array<array-key, mixed> the EXIF tags, empty when the file has none or cannot be read,
	 *                                 or when PHP lacks the exif extension (recommended, not required)
	 */
	private static function exif(File $file): array {
		if (!function_exists('exif_read_data')) {
			return [];
		}
		try {
			$stream = $file->fopen('r');
		} catch (\Throwable) {
			return [];
		}
		if (!is_resource($stream)) {
			return [];
		}
		$tags = self::readExif($stream) ?? self::readHeifExif($stream);
		fclose($stream);
		return $tags ?? [];
	}

	/**
	 * @param resource $stream
	 * @return array<array-key, mixed>|null
	 */
	private static function readExif($stream): ?array {
		// Malformed tags make exif_read_data warn; a photo without readable EXIF is a normal case.
		$tags = @exif_read_data($stream);
		return is_array($tags) ? $tags : null;
	}

	/**
	 * The tags of a HEIC or AVIF, which the exif extension cannot open: its EXIF block is a TIFF
	 * that the extension reads on its own.
	 *
	 * @param resource $stream
	 * @return array<array-key, mixed>|null
	 */
	private static function readHeifExif($stream): ?array {
		$tiff = HeifExif::tiff($stream);
		if ($tiff === null) {
			return null;
		}
		$block = fopen('php://memory', 'r+b');
		if ($block === false) {
			return null;
		}
		fwrite($block, $tiff);
		rewind($block);
		$tags = self::readExif($block);
		fclose($block);
		return $tags;
	}

	/**
	 * Extracts a capture timestamp from common camera filenames (e.g. `IMG_20261010_143022.jpg`,
	 * `PXL_20261010_143022123.jpg`, `2026-10-10 14.30.22.jpg`) when EXIF lacks DateTimeOriginal.
	 */
	public static function timeFromFilename(?string $filename): ?string {
		if ($filename === null || $filename === '') {
			return null;
		}
		$patterns = [
			'/(?:^|[^0-9])(\d{4})(\d{2})(\d{2})[_-](\d{2})(\d{2})(\d{2})(?:\d{3})?(?:[^0-9]|$)/',
			'/(?:^|[^0-9])(\d{4})-(\d{2})-(\d{2})[ T_](\d{2})[.:-](\d{2})[.:-](\d{2})(?:[^0-9]|$)/',
		];
		foreach ($patterns as $pattern) {
			if (preg_match($pattern, $filename, $m) !== 1) {
				continue;
			}
			$year = (int)$m[1];
			$month = (int)$m[2];
			$day = (int)$m[3];
			$hour = (int)$m[4];
			$minute = (int)$m[5];
			$second = (int)$m[6];
			if (
				$year >= 1990 && $year <= 2100
				&& checkdate($month, $day, $year)
				&& $hour <= 23 && $minute <= 59 && $second <= 59
			) {
				return sprintf('%04d-%02d-%02dT%02d:%02d:%02d', $year, $month, $day, $hour, $minute, $second);
			}
		}
		return null;
	}

	/** @param array<array-key, mixed> $exif */
	private static function exifTime(array $exif): ?string {
		/** @psalm-suppress MixedAssignment */
		$value = $exif['DateTimeOriginal'] ?? null;
		$time = is_string($value) ? \DateTimeImmutable::createFromFormat(self::EXIF_TIME_FORMAT, $value, new \DateTimeZone('UTC')) : false;
		return $time === false ? null : $time->format(self::TIME_FORMAT);
	}

	/**
	 * @param array<array-key, mixed> $exif
	 * @return array{float, float}|null
	 */
	private static function exifPosition(array $exif): ?array {
		$latitude = self::degrees($exif['GPSLatitude'] ?? null, $exif['GPSLatitudeRef'] ?? null, 'S');
		$longitude = self::degrees($exif['GPSLongitude'] ?? null, $exif['GPSLongitudeRef'] ?? null, 'W');
		if ($latitude === null || $longitude === null) {
			return null;
		}
		return self::position(['latitude' => $latitude, 'longitude' => $longitude]);
	}

	/** Degrees, minutes and seconds as EXIF rationals ("64/1") to signed decimal degrees. */
	private static function degrees(mixed $parts, mixed $reference, string $negative): ?float {
		if (!is_array($parts) || count($parts) !== 3) {
			return null;
		}
		$values = [];
		/** @psalm-suppress MixedAssignment */
		foreach (array_values($parts) as $part) {
			$fraction = is_string($part) ? explode('/', $part) : [];
			if (count($fraction) !== 2 || !is_numeric($fraction[0]) || !is_numeric($fraction[1]) || (float)$fraction[1] === 0.0) {
				return null;
			}
			$values[] = (float)$fraction[0] / (float)$fraction[1];
		}
		$degrees = $values[0] + $values[1] / 60 + $values[2] / 3600;
		return $reference === $negative ? -$degrees : $degrees;
	}
}
