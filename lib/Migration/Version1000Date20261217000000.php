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
 * Persists calculated road and walking routes for trips so they survive upgrades and cache clears.
 *
 * @psalm-suppress UnusedClass discovered by the migration service
 */
#[CreateTable(table: 'tripbook_trip_routes', description: 'Calculated road and walking routes for trips')]
class Version1000Date20261217000000 extends SimpleMigrationStep {
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		if ($schema->hasTable('tripbook_trip_routes')) {
			return null;
		}

		$table = $schema->createTable('tripbook_trip_routes');
		$table->addColumn('user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
		$table->addColumn('trip_id', Types::STRING, ['notnull' => true, 'length' => 36]);
		$table->addColumn('scope', Types::STRING, ['notnull' => true, 'length' => 32]);
		$table->addColumn('points_hash', Types::STRING, ['notnull' => true, 'length' => 64]);
		$table->addColumn('distance_m', Types::INTEGER, ['notnull' => true]);
		// Leaving length unset maps to LONGTEXT on MySQL/MariaDB so long trips never truncate.
		$table->addColumn('route', Types::TEXT, ['notnull' => true]);
		$table->setPrimaryKey(['user_id', 'trip_id', 'scope']);
		return $schema;
	}
}
