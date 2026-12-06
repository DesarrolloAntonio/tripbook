<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\Attributes\AddColumn;
use OCP\Migration\Attributes\ColumnType;
use OCP\Migration\Attributes\CreateTable;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * The stops of a trip, and the stop each trip photo belongs to.
 *
 * @psalm-suppress UnusedClass discovered by the migration service
 */
#[CreateTable(table: 'tripbook_stops', description: 'Stops of trips (syncable)')]
#[AddColumn(table: 'tripbook_trip_photos', name: 'stop_id', type: ColumnType::STRING, description: 'Stop the photo belongs to')]
class Version1000Date20261209000000 extends SimpleMigrationStep {
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		if ($schema->hasTable('tripbook_stops')) {
			return null;
		}
		$stops = $schema->createTable('tripbook_stops');
		SyncTableColumns::add($stops);
		$stops->addColumn('trip_id', Types::STRING, ['notnull' => true, 'length' => 36]);
		$stops->addColumn('name', Types::STRING, ['notnull' => false, 'length' => 255]);
		$stops->setPrimaryKey(['id']);
		$stops->addIndex(['user_id', 'version'], 'tripbook_stops_uv');
		$stops->addIndex(['user_id', 'trip_id'], 'tripbook_stops_trip');

		$photos = $schema->getTable('tripbook_trip_photos');
		$photos->addColumn('stop_id', Types::STRING, ['notnull' => false, 'length' => 36]);
		$photos->addIndex(['user_id', 'stop_id'], 'tripbook_tphotos_stop');
		return $schema;
	}
}
