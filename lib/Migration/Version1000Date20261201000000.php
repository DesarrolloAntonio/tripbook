<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Schema\ColumnType;
use OCP\DB\Schema\ITable;
use OCP\DB\Types;
use OCP\Migration\Attributes\CreateTable;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * @psalm-suppress UnusedClass discovered by the migration service
 */
#[CreateTable(table: 'tripbook_places', description: 'Places of the travel library (syncable)')]
#[CreateTable(table: 'tripbook_collections', description: 'Collections of places (syncable)')]
#[CreateTable(table: 'tripbook_memberships', description: 'Place to collection links (syncable)')]
#[CreateTable(table: 'tripbook_photos', description: 'Photos of places (syncable)')]
#[CreateTable(table: 'tripbook_travel', description: 'Travel time from home to each place')]
#[CreateTable(table: 'tripbook_users', description: 'Per-user sync state and settings')]
#[CreateTable(table: 'tripbook_clients', description: 'Sync clients and their last applied mutation')]
class Version1000Date20261201000000 extends SimpleMigrationStep {
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();

		if ($schema->hasTable('tripbook_places')) {
			return null;
		}

		$table = $schema->createTable('tripbook_places');
		$this->addSyncColumns($table);
		$table->addColumn('name', Types::STRING, ['notnull' => true, 'length' => 255]);
		$table->addColumn('description', Types::TEXT, ['notnull' => false]);
		$table->addColumn('latitude', Types::FLOAT, ['notnull' => false]);
		$table->addColumn('longitude', Types::FLOAT, ['notnull' => false]);
		$table->addColumn('location_text', Types::STRING, ['notnull' => false, 'length' => 255]);
		$table->addColumn('category', Types::STRING, ['notnull' => true, 'length' => 16]);
		$table->addColumn('status', Types::STRING, ['notnull' => true, 'length' => 16]);
		$table->addColumn('rating', Types::SMALLINT, ['notnull' => false]);
		$table->addColumn('link', Types::STRING, ['notnull' => false, 'length' => 2048]);
		$table->addColumn('source_url', Types::STRING, ['notnull' => false, 'length' => 2048]);
		$table->addColumn('tags', ColumnType::Json, ['notnull' => true]);
		$table->addColumn('cover_photo_id', Types::STRING, ['notnull' => false, 'length' => 36]);
		$table->setPrimaryKey(['id']);
		$table->addIndex(['user_id', 'version'], 'tripbook_places_uv');

		$table = $schema->createTable('tripbook_collections');
		$this->addSyncColumns($table);
		$table->addColumn('name', Types::STRING, ['notnull' => true, 'length' => 255]);
		$table->addColumn('description', Types::TEXT, ['notnull' => false]);
		$table->setPrimaryKey(['id']);
		$table->addIndex(['user_id', 'version'], 'tripbook_colls_uv');

		$table = $schema->createTable('tripbook_memberships');
		$this->addSyncColumns($table);
		$table->addColumn('place_id', Types::STRING, ['notnull' => true, 'length' => 36]);
		$table->addColumn('collection_id', Types::STRING, ['notnull' => true, 'length' => 36]);
		$table->setPrimaryKey(['id']);
		$table->addIndex(['user_id', 'version'], 'tripbook_membs_uv');
		$table->addUniqueIndex(['user_id', 'place_id', 'collection_id'], 'tripbook_membs_pair');

		$table = $schema->createTable('tripbook_photos');
		$this->addSyncColumns($table);
		$table->addColumn('place_id', Types::STRING, ['notnull' => true, 'length' => 36]);
		$table->addColumn('position', Types::INTEGER, ['notnull' => true]);
		$table->addColumn('caption', Types::STRING, ['notnull' => false, 'length' => 512]);
		$table->addColumn('file_id', Types::BIGINT, ['notnull' => false]);
		$table->addColumn('mime', Types::STRING, ['notnull' => false, 'length' => 64]);
		$table->setPrimaryKey(['id']);
		$table->addIndex(['user_id', 'version'], 'tripbook_photos_uv');
		$table->addIndex(['user_id', 'place_id'], 'tripbook_photos_place');

		$table = $schema->createTable('tripbook_travel');
		$table->addColumn('place_id', Types::STRING, ['notnull' => true, 'length' => 36]);
		$table->addColumn('user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
		$table->addColumn('duration_s', Types::INTEGER, ['notnull' => false]);
		$table->addColumn('distance_m', Types::INTEGER, ['notnull' => false]);
		$table->addColumn('status', Types::STRING, ['notnull' => true, 'length' => 16]);
		$table->addColumn('version', Types::BIGINT, ['notnull' => true, 'default' => 0]);
		$table->setPrimaryKey(['place_id', 'user_id']);

		$table = $schema->createTable('tripbook_users');
		$table->addColumn('user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
		$table->addColumn('version', Types::BIGINT, ['notnull' => true, 'default' => 0]);
		$table->addColumn('purged_version', Types::BIGINT, ['notnull' => true, 'default' => 0]);
		$table->addColumn('home_lat', Types::FLOAT, ['notnull' => false]);
		$table->addColumn('home_lon', Types::FLOAT, ['notnull' => false]);
		$table->addColumn('home_label', Types::STRING, ['notnull' => false, 'length' => 255]);
		$table->addColumn('photo_folder', Types::STRING, ['notnull' => true, 'length' => 255, 'default' => 'Tripbook']);
		$table->addColumn('settings_version', Types::BIGINT, ['notnull' => true, 'default' => 0]);
		$table->setPrimaryKey(['user_id']);

		$table = $schema->createTable('tripbook_clients');
		$table->addColumn('client_id', Types::STRING, ['notnull' => true, 'length' => 36]);
		$table->addColumn('user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
		$table->addColumn('last_mutation_id', Types::BIGINT, ['notnull' => true, 'default' => 0]);
		$table->addColumn('last_seen', Types::DATETIME_IMMUTABLE, ['notnull' => true]);
		$table->setPrimaryKey(['client_id']);
		$table->addIndex(['user_id'], 'tripbook_clients_user');

		return $schema;
	}

	/**
	 * Columns shared by every syncable table.
	 */
	private function addSyncColumns(ITable $table): void {
		$table->addColumn('id', Types::STRING, ['notnull' => true, 'length' => 36]);
		$table->addColumn('user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
		$table->addColumn('version', Types::BIGINT, ['notnull' => true, 'default' => 0]);
		$table->addColumn('field_versions', ColumnType::Json, ['notnull' => true]);
		// Nextcloud requires boolean columns to be nullable (Oracle cannot store false in NOT NULL).
		$table->addColumn('deleted', Types::BOOLEAN, ['notnull' => false, 'default' => false]);
		$table->addColumn('created_at', Types::DATETIME_IMMUTABLE, ['notnull' => true]);
		$table->addColumn('updated_at', Types::DATETIME_IMMUTABLE, ['notnull' => true]);
	}
}
