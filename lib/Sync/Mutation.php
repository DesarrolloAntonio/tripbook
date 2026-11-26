<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Sync;

/**
 * One write request, whatever its origin (sync push, REST, jobs).
 *
 * $type is an EntityType value, $op is "upsert" or "delete", $fields uses the
 * camelCase API field names. Both are validated by EntityWriter::apply(), not here,
 * so that bad input becomes a "rejected" result instead of an exception.
 */
final readonly class Mutation {
	public const string UPSERT = 'upsert';
	public const string DELETE = 'delete';

	/**
	 * @param array<string, mixed> $fields
	 */
	public function __construct(
		public string $type,
		public string $id,
		public string $op,
		public ?int $baseVersion,
		public array $fields,
	) {
	}
}
