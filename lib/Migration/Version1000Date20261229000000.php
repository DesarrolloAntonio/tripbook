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
 * Adds lodging, transport and activity bookings with Nextcloud Files attachments per trip.
 *
 * @psalm-suppress UnusedClass discovered by the migration service
 */
#[CreateTable(table: 'tripbook_trip_bookings', description: 'Lodging, transport and activity bookings with Nextcloud Files attachments')]
class Version1000Date20261229000000 extends SimpleMigrationStep {
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		if ($schema->hasTable('tripbook_trip_bookings')) {
			return null;
		}

		$table = $schema->createTable('tripbook_trip_bookings');
		$table->addColumn('id', Types::STRING, ['notnull' => true, 'length' => 36]);
		$table->addColumn('user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
		$table->addColumn('trip_id', Types::STRING, ['notnull' => true, 'length' => 36]);
		$table->addColumn('kind', Types::STRING, ['notnull' => true, 'length' => 24]);
		$table->addColumn('title', Types::STRING, ['notnull' => true, 'length' => 200]);
		$table->addColumn('start_date', Types::STRING, ['notnull' => false, 'length' => 10]);
		$table->addColumn('start_time', Types::STRING, ['notnull' => false, 'length' => 5]);
		$table->addColumn('end_date', Types::STRING, ['notnull' => false, 'length' => 10]);
		$table->addColumn('end_time', Types::STRING, ['notnull' => false, 'length' => 5]);
		$table->addColumn('location', Types::STRING, ['notnull' => false, 'length' => 255]);
		$table->addColumn('provider', Types::STRING, ['notnull' => false, 'length' => 120]);
		$table->addColumn('confirmation_code', Types::STRING, ['notnull' => false, 'length' => 120]);
		$table->addColumn('url', Types::STRING, ['notnull' => false, 'length' => 2048]);
		$table->addColumn('notes', Types::TEXT, ['notnull' => false]);
		$table->addColumn('file_ids', Types::TEXT, ['notnull' => true]);
		$table->addColumn('position', Types::INTEGER, ['notnull' => true, 'default' => 0]);
		$table->addColumn('created_at', Types::DATETIME, ['notnull' => true]);
		$table->addColumn('updated_at', Types::DATETIME, ['notnull' => true]);
		$table->setPrimaryKey(['id']);
		$table->addIndex(['user_id', 'trip_id'], 'tripbook_bookings_trip');
		return $schema;
	}
}
