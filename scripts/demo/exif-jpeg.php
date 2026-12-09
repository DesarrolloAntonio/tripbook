<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/**
 * Downloads the scaled JPEG of a Wikimedia Commons file, retrying politely on HTTP 429.
 *
 * @throws RuntimeException when the download fails or is not a JPEG
 */
function fetchCommonsJpeg(string $fileName): string {
	$photo = commonsPhoto($fileName);
	$context = stream_context_create(['http' => [
		'header' => 'User-Agent: ' . COMMONS_USER_AGENT,
		'ignore_errors' => true,
	]]);
	$status = 0;
	for ($attempt = 1; $attempt <= 4; $attempt++) {
		$bytes = @file_get_contents($photo['fullUrl'], false, $context);
		$headers = $http_response_header ?? [];
		$status = (int)(explode(' ', $headers[0] ?? '')[1] ?? 0);
		if ($bytes !== false && $status >= 200 && $status < 300 && str_starts_with($bytes, "\xFF\xD8")) {
			// Pause briefly between downloads to respect Wikimedia thumbnail rate limits.
			usleep(500_000);
			return $bytes;
		}
		if ($status !== 429 && $status !== 503) {
			break;
		}
		$wait = retryAfterSeconds($headers) ?? ($attempt * 2);
		sleep(min($wait, 15));
	}
	throw new RuntimeException("Could not download JPEG for $fileName (status $status)");
}

/** @param list<string> $headers */
function retryAfterSeconds(array $headers): ?int {
	foreach ($headers as $header) {
		if (stripos($header, 'Retry-After:') === 0) {
			$value = trim(substr($header, 12));
			if (ctype_digit($value)) {
				return max(1, (int)$value);
			}
		}
	}
	return null;
}

/**
 * A minimal gradient JPEG generated via GD, used as offline fallback when Commons is unreachable.
 *
 * @throws RuntimeException when GD cannot encode a JPEG
 */
function fallbackJpeg(int $hue): string {
	if (!function_exists('imagecreatetruecolor') || !function_exists('imagejpeg')) {
		throw new RuntimeException('GD extension is required for JPEG fallback');
	}
	$image = imagecreatetruecolor(PHOTO_WIDTH, PHOTO_HEIGHT);
	for ($y = 0; $y < PHOTO_HEIGHT; $y++) {
		$lightness = 0.35 + 0.35 * $y / PHOTO_HEIGHT;
		[$red, $green, $blue] = hslToRgb($hue, 0.55, $lightness);
		$color = imagecolorallocate($image, $red, $green, $blue);
		if ($color !== false) {
			imageline($image, 0, $y, PHOTO_WIDTH - 1, $y, $color);
		}
	}
	ob_start();
	imagejpeg($image, null, 85);
	$bytes = ob_get_clean();
	if (!is_string($bytes) || !str_starts_with($bytes, "\xFF\xD8")) {
		throw new RuntimeException('Could not encode fallback JPEG');
	}
	return $bytes;
}

/**
 * Returns a copy of the JPEG with a clean EXIF APP1 block holding DateTimeOriginal and GPS coordinates.
 *
 * Existing APP1 Exif segments are replaced so exif_read_data() always reads the demo capture time
 * and location regardless of what metadata the source photo carried.
 */
function injectExif(string $jpeg, string $takenAt, float $latitude, float $longitude): string {
	if (!str_starts_with($jpeg, "\xFF\xD8")) {
		throw new RuntimeException('Expected JPEG bytes starting with SOI marker');
	}
	$stripped = stripExifApp1($jpeg);
	$app1 = buildExifApp1($takenAt, $latitude, $longitude);
	return "\xFF\xD8" . $app1 . substr($stripped, 2);
}

/** Removes any existing APP1 Exif segments before the Start of Scan (SOS) marker. */
function stripExifApp1(string $jpeg): string {
	$length = strlen($jpeg);
	$out = "\xFF\xD8";
	$pos = 2;
	while ($pos + 2 <= $length) {
		if ($jpeg[$pos] !== "\xFF") {
			$out .= substr($jpeg, $pos);
			break;
		}
		$marker = ord($jpeg[$pos + 1]);
		// SOS (0xDA) or EOI (0xD9): copy the rest of the stream verbatim.
		if ($marker === 0xDA || $marker === 0xD9) {
			$out .= substr($jpeg, $pos);
			break;
		}
		if ($pos + 4 > $length) {
			$out .= substr($jpeg, $pos);
			break;
		}
		$segLen = unpack('n', substr($jpeg, $pos + 2, 2))[1];
		$segment = substr($jpeg, $pos, 2 + $segLen);
		$isExif = $marker === 0xE1 && str_starts_with(substr($segment, 4), "Exif\0\0");
		if (!$isExif) {
			$out .= $segment;
		}
		$pos += 2 + $segLen;
	}
	return $out;
}

/** Builds a little-endian TIFF EXIF APP1 segment with DateTimeOriginal and GPS lat/lon. */
function buildExifApp1(string $takenAt, float $latitude, float $longitude): string {
	// TIFF header (8 bytes) + IFD0 (30 bytes) + ExifIFD (18 bytes) + GPSIFD (54 bytes) = 110 bytes.
	$exifIfdOffset = 8 + 30;
	$gpsIfdOffset = $exifIfdOffset + 18;
	$dataOffset = $gpsIfdOffset + 54;

	$dateOffset = $dataOffset;
	$latOffset = $dateOffset + 20;
	$lonOffset = $latOffset + 24;

	$tiffHeader = 'II' . pack('vV', 42, 8);

	// IFD0: ExifIFDPointer (0x8769) and GPSInfoIFDPointer (0x8825)
	$ifd0 = pack('v', 2)
		. pack('vvVV', 0x8769, 4, 1, $exifIfdOffset)
		. pack('vvVV', 0x8825, 4, 1, $gpsIfdOffset)
		. pack('V', 0);

	// ExifIFD: DateTimeOriginal (0x9003), 20 bytes ASCII including trailing NUL
	$exifIfd = pack('v', 1)
		. pack('vvVV', 0x9003, 2, 20, $dateOffset)
		. pack('V', 0);

	// GPSIFD: LatitudeRef, Latitude, LongitudeRef, Longitude
	$latRef = ($latitude >= 0 ? 'N' : 'S') . "\0\0\0";
	$lonRef = ($longitude >= 0 ? 'E' : 'W') . "\0\0\0";
	$gpsIfd = pack('v', 4)
		. pack('vvV', 0x0001, 2, 2) . $latRef
		. pack('vvVV', 0x0002, 5, 3, $latOffset)
		. pack('vvV', 0x0003, 2, 2) . $lonRef
		. pack('vvVV', 0x0004, 5, 3, $lonOffset)
		. pack('V', 0);

	$dateBytes = str_pad(substr($takenAt, 0, 19), 20, "\0");
	$tiff = $tiffHeader
		. $ifd0
		. $exifIfd
		. $gpsIfd
		. $dateBytes
		. packDmsRationals(abs($latitude))
		. packDmsRationals(abs($longitude));

	$payload = "Exif\0\0" . $tiff;
	return "\xFF\xE1" . pack('n', 2 + strlen($payload)) . $payload;
}

/** Encodes a positive decimal degree value as three unsigned TIFF RATIONALs (deg, min, sec*100/100). */
function packDmsRationals(float $degrees): string {
	$d = (int)floor($degrees);
	$minutesFloat = ($degrees - $d) * 60.0;
	$m = (int)floor($minutesFloat);
	$sHundredths = (int)round(($minutesFloat - $m) * 60.0 * 100.0);
	if ($sHundredths >= 6000) {
		$sHundredths = 0;
		$m++;
	}
	if ($m >= 60) {
		$m = 0;
		$d++;
	}
	return pack('VVVVVV', $d, 1, $m, 1, $sHundredths, 100);
}
