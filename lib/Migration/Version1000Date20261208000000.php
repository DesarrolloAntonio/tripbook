<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Schema\ColumnType;
use OCP\DB\Types;
use OCP\Migration\Attributes\CreateTable;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Trips and the photos that tell them (references to files in the user's Files).
 *
 * @psalm-suppress UnusedClass discovered by the migration service
 */
#[CreateTable(table: 'tripbook_trips', description: 'Trips (syncable)')]
#[CreateTable(table: 'tripbook_trip_photos', description: 'Photos of trips: references to files (syncable)')]
class Version1000Date20261208000000 extends SimpleMigrationStep {
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		if ($schema->hasTable('tripbook_trips')) {
			return null;
		}

		$trips = $schema->createTable('tripbook_trips');
		SyncTableColumns::add($trips);
		$trips->addColumn('name', Types::STRING, ['notnull' => true, 'length' => 255]);
		$trips->addColumn('start_date', Types::STRING, ['notnull' => false, 'length' => 10]);
		$trips->addColumn('end_date', Types::STRING, ['notnull' => false, 'length' => 10]);
		$trips->addColumn('notes', Types::TEXT, ['notnull' => false]);
		$trips->addColumn('cover_photo_id', Types::STRING, ['notnull' => false, 'length' => 36]);
		$trips->addColumn('source', ColumnType::Json, ['notnull' => false]);
		$trips->setPrimaryKey(['id']);
		$trips->addIndex(['user_id', 'version'], 'tripbook_trips_uv');

		$photos = $schema->createTable('tripbook_trip_photos');
		SyncTableColumns::add($photos);
		$photos->addColumn('trip_id', Types::STRING, ['notnull' => true, 'length' => 36]);
		$photos->addColumn('file_id', Types::BIGINT, ['notnull' => true]);
		$photos->addColumn('taken_at', Types::STRING, ['notnull' => false, 'length' => 19]);
		$photos->addColumn('latitude', Types::FLOAT, ['notnull' => false]);
		$photos->addColumn('longitude', Types::FLOAT, ['notnull' => false]);
		// Nextcloud requires boolean columns to be nullable (Oracle cannot store false in NOT NULL).
		$photos->addColumn('hidden', Types::BOOLEAN, ['notnull' => false, 'default' => false]);
		$photos->setPrimaryKey(['id']);
		$photos->addIndex(['user_id', 'version'], 'tripbook_tphotos_uv');
		$photos->addIndex(['user_id', 'trip_id'], 'tripbook_tphotos_trip');
		$photos->addIndex(['trip_id', 'file_id'], 'tripbook_tphotos_file');
		return $schema;
	}
}
