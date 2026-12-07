<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\Attributes\CreateTable;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Revocable public share links for trips, with per-section visibility toggles.
 *
 * @psalm-suppress UnusedClass discovered by the migration service
 */
#[CreateTable(table: 'tripbook_trip_shares', description: 'Revocable public share links for trips')]
class Version1000Date20261214000000 extends SimpleMigrationStep {
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		if ($schema->hasTable('tripbook_trip_shares')) {
			return null;
		}

		$table = $schema->createTable('tripbook_trip_shares');
		$table->addColumn('trip_id', Types::STRING, ['notnull' => true, 'length' => 36]);
		$table->addColumn('user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
		$table->addColumn('token', Types::STRING, ['notnull' => true, 'length' => 64]);
		$table->addColumn('show_map', Types::BOOLEAN, ['notnull' => true, 'default' => true]);
		$table->addColumn('show_figures', Types::BOOLEAN, ['notnull' => true, 'default' => true]);
		$table->addColumn('show_days', Types::BOOLEAN, ['notnull' => true, 'default' => true]);
		$table->addColumn('show_notes', Types::BOOLEAN, ['notnull' => true, 'default' => true]);
		$table->addColumn('show_photos', Types::BOOLEAN, ['notnull' => true, 'default' => true]);
		$table->addColumn('created_at', Types::DATETIME_IMMUTABLE, ['notnull' => true]);
		$table->addColumn('updated_at', Types::DATETIME_IMMUTABLE, ['notnull' => true]);
		$table->setPrimaryKey(['trip_id']);
		$table->addUniqueIndex(['token'], 'tripbook_trip_shares_token');
		$table->addIndex(['user_id'], 'tripbook_trip_shares_user');
		return $schema;
	}
}
