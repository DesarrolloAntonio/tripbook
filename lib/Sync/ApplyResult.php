<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Viajes contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Viajes\Sync;

/**
 * Outcome of EntityWriter::apply().
 *
 * - applied: $version is the row version (new, or unchanged for a no-op), $server the row.
 * - conflict: $conflictFields kept the server value; $version/$server describe the row after
 *   the non-conflicting fields were applied (or untouched with abortOnConflict).
 * - rejected: $reason is validation|not_found|deleted|invalid_id; $version is null; $server is
 *   ['errors' => [field => message]] for validation, the tombstone for deleted, null otherwise.
 *
 * @psalm-suppress PossiblyUnusedProperty read by the push and REST layers (later tasks)
 */
final readonly class ApplyResult {
	public const string APPLIED = 'applied';
	public const string CONFLICT = 'conflict';
	public const string REJECTED = 'rejected';

	public const string REASON_VALIDATION = 'validation';
	public const string REASON_NOT_FOUND = 'not_found';
	public const string REASON_DELETED = 'deleted';
	public const string REASON_INVALID_ID = 'invalid_id';
	public const string REASON_DUPLICATE = 'duplicate';

	/**
	 * @param list<string> $conflictFields
	 * @param array<string, mixed>|null $server
	 */
	public function __construct(
		public string $status,
		public ?int $version,
		public ?string $reason,
		public array $conflictFields,
		public ?array $server,
	) {
	}

	/** @param array<string, mixed> $server */
	public static function applied(int $version, array $server): self {
		return new self(self::APPLIED, $version, null, [], $server);
	}

	/**
	 * @param list<string> $conflictFields
	 * @param array<string, mixed> $server
	 */
	public static function conflict(int $version, array $conflictFields, array $server): self {
		return new self(self::CONFLICT, $version, null, $conflictFields, $server);
	}

	/** @param array<string, mixed>|null $server */
	public static function rejected(string $reason, ?array $server = null): self {
		return new self(self::REJECTED, null, $reason, [], $server);
	}

	/** @param array<string, string> $errors */
	public static function invalid(array $errors): self {
		return self::rejected(self::REASON_VALIDATION, ['errors' => $errors]);
	}
}
