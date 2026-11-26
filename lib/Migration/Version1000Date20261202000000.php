<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\Attributes\AddIndex;
use OCP\Migration\Attributes\DropIndex;
use OCP\Migration\Attributes\IndexType;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * A membership that was removed stays in the table as a tombstone (clients must learn about
 * the deletion), so the pair (user, place, collection) cannot be unique: re-adding a place to
 * a collection creates a new row next to the tombstone. EntityWriter keeps live pairs unique.
 *
 * @psalm-suppress UnusedClass discovered by the migration service
 */
#[DropIndex(table: 'tripbook_memberships', type: IndexType::UNIQUE, description: 'Live pairs are kept unique by the entity writer')]
#[AddIndex(table: 'tripbook_memberships', type: IndexType::INDEX, description: 'Pair lookup')]
class Version1000Date20261202000000 extends SimpleMigrationStep {
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		if (!$schema->hasTable('tripbook_memberships')) {
			return null;
		}
		$table = $schema->getTable('tripbook_memberships');
		if (!$table->hasIndex('tripbook_membs_pair')) {
			return null;
		}

		$table->dropIndex('tripbook_membs_pair');
		$table->addIndex(['user_id', 'place_id', 'collection_id'], 'tripbook_membs_lookup');
		return $schema;
	}
}
