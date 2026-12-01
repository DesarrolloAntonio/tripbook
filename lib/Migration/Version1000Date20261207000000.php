<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\Attributes\ColumnType;
use OCP\Migration\Attributes\CreateTable;
use OCP\Migration\Attributes\ModifyColumn;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Custom categories: a syncable table, and a place's category column wide enough for the id of
 * one (a built-in key or a UUID).
 *
 * @psalm-suppress UnusedClass discovered by the migration service
 */
#[CreateTable(table: 'tripbook_categories', description: 'Custom categories of places (syncable)')]
#[ModifyColumn(table: 'tripbook_places', name: 'category', type: ColumnType::STRING, description: 'Holds a built-in key or a category id')]
class Version1000Date20261207000000 extends SimpleMigrationStep {
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		if ($schema->hasTable('tripbook_categories')) {
			return null;
		}

		$table = $schema->createTable('tripbook_categories');
		SyncTableColumns::add($table);
		$table->addColumn('name', Types::STRING, ['notnull' => true, 'length' => 64]);
		$table->addColumn('icon', Types::STRING, ['notnull' => true, 'length' => 64]);
		$table->addColumn('color', Types::STRING, ['notnull' => true, 'length' => 32]);
		$table->setPrimaryKey(['id']);
		$table->addIndex(['user_id', 'version'], 'tripbook_cats_uv');

		$schema->getTable('tripbook_places')->getColumn('category')->setLength(36);
		return $schema;
	}
}
