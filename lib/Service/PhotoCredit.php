<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

use OCA\Tripbook\Sync\Validator\PhotoValidator;

/**
 * The attribution of an imported photo: "{author}, {license}", or the license alone.
 */
final class PhotoCredit {
	private const string SEPARATOR = ', ';
	private const string ELLIPSIS = '…';

	/**
	 * Commons credits can be long (whole contact lines): the author is cut so that the
	 * attribution fits PhotoValidator::MAX_ATTRIBUTION_LENGTH and the license always survives.
	 *
	 * @param string $license non-empty
	 */
	public static function attribution(string $author, string $license): string {
		$author = trim((string)preg_replace('/\s+/u', ' ', $author));
		$license = trim($license);
		if ($author === '') {
			return $license;
		}
		$room = PhotoValidator::MAX_ATTRIBUTION_LENGTH - mb_strlen(self::SEPARATOR . $license);
		if (mb_strlen($author) > $room) {
			$author = rtrim(mb_substr($author, 0, max(0, $room - mb_strlen(self::ELLIPSIS)))) . self::ELLIPSIS;
		}
		return $author . self::SEPARATOR . $license;
	}
}
