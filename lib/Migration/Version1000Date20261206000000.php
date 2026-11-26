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
 * "Fill in from the web" requests and their drafts, kept for a day (cache and job state).
 *
 * @psalm-suppress UnusedClass discovered by the migration service
 */
#[CreateTable(table: 'tripbook_autofill', description: 'Autofill requests and their drafts, purged after a day')]
class Version1000Date20261206000000 extends SimpleMigrationStep {
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		if ($schema->hasTable('tripbook_autofill')) {
			return null;
		}

		$table = $schema->createTable('tripbook_autofill');
		$table->addColumn('id', Types::STRING, ['notnull' => true, 'length' => 36]);
		$table->addColumn('user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
		$table->addColumn('query', Types::STRING, ['notnull' => true, 'length' => 255]);
		$table->addColumn('lang', Types::STRING, ['notnull' => true, 'length' => 16]);
		$table->addColumn('status', Types::STRING, ['notnull' => true, 'length' => 16]);
		// Only read and written whole, never in a WHERE clause.
		$table->addColumn('draft', ColumnType::Json, ['notnull' => false]);
		$table->addColumn('sources', ColumnType::Json, ['notnull' => false]);
		$table->addColumn('created_at', Types::DATETIME_IMMUTABLE, ['notnull' => true]);
		$table->setPrimaryKey(['id']);
		$table->addIndex(['user_id', 'created_at'], 'tripbook_autofill_user');
		return $schema;
	}
}
