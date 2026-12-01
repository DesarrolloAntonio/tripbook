<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Sync\Validator;

use OCA\Tripbook\Db\Category;
use OCA\Tripbook\Db\Collection;
use OCA\Tripbook\Db\Membership;
use OCA\Tripbook\Db\Photo;
use OCA\Tripbook\Db\Place;
use OCA\Tripbook\Exception\ValidationFailed;

/**
 * Entity-specific rules used by EntityWriter. Field names are the camelCase API names,
 * which are also the entity property names.
 */
interface EntityValidator {
	/**
	 * Validates and normalizes the submitted fields (only those; no defaults added).
	 *
	 * @param array<string, mixed> $fields
	 * @param Place|Collection|Membership|Photo|Category|null $current the live row, null when creating
	 * @return array<string, mixed> normalized values, same keys as $fields
	 * @throws ValidationFailed with every offending field (unknown fields included)
	 */
	public function validate(array $fields, Place|Collection|Membership|Photo|Category|null $current): array;

	/**
	 * Values for fields that were not submitted when a row is created.
	 *
	 * @return array<string, mixed>
	 */
	public function defaults(): array;

	/**
	 * Groups of fields that only make sense together: if one field of a group conflicts,
	 * every submitted field of the group is treated as conflicting (none is applied).
	 *
	 * @return list<list<string>>
	 */
	public function coupledFields(): array;
}
