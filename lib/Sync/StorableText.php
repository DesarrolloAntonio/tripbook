<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Sync;

use OCA\Tripbook\Exception\ValidationFailed;
use OCP\IDBConnection;

/**
 * Whether the database can store the text of a write. A MySQL not converted to utf8mb4 takes
 * no character of four bytes (most emoji), and fails on one with an error no client can act on.
 */
final readonly class StorableText {
	private const string FOUR_BYTE_CHARACTER = '/[\x{10000}-\x{10FFFF}]/u';

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private IDBConnection $connection,
	) {
	}

	/**
	 * @param array<string, mixed> $fields
	 * @throws ValidationFailed naming every field this database cannot store
	 */
	public function check(array $fields): void {
		if ($this->connection->supports4ByteText()) {
			return;
		}
		$errors = array_fill_keys(array_keys(array_filter($fields, self::hasFourByteCharacter(...))), 'emoji and other 4-byte characters cannot be stored by the database of this server');
		if ($errors !== []) {
			throw new ValidationFailed($errors);
		}
	}

	/** A text, or a list of texts as `tags` is. */
	private static function hasFourByteCharacter(mixed $value): bool {
		if (is_array($value)) {
			return array_filter($value, self::hasFourByteCharacter(...)) !== [];
		}
		return is_string($value) && preg_match(self::FOUR_BYTE_CHARACTER, $value) === 1;
	}
}
