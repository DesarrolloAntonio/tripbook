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
 * Adds optional budget fields (`budget_amount`, `budget_currency`) on trips and the syncable
 * `tripbook_trip_expenses` table for per-trip expenses with zero-copy Nextcloud Files receipts.
 *
 * @psalm-suppress UnusedClass discovered by the migration service
 */
#[AddColumn(table: 'tripbook_trips', name: 'budget_amount', type: ColumnType::FLOAT, description: 'Optional trip budget amount')]
#[AddColumn(table: 'tripbook_trips', name: 'budget_currency', type: ColumnType::STRING, description: 'ISO 4217 currency code of the trip budget')]
#[CreateTable(table: 'tripbook_trip_expenses', description: 'Per-trip expenses with zero-copy Nextcloud Files receipt attachments (syncable)')]
class Version1000Date20261231000000 extends SimpleMigrationStep {
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		$changed = false;

		if ($schema->hasTable('tripbook_trips')) {
			$trips = $schema->getTable('tripbook_trips');
			if (!$trips->hasColumn('budget_amount')) {
				$trips->addColumn('budget_amount', Types::FLOAT, ['notnull' => false]);
				$changed = true;
			}
			if (!$trips->hasColumn('budget_currency')) {
				$trips->addColumn('budget_currency', Types::STRING, ['notnull' => false, 'length' => 3]);
				$changed = true;
			}
		}

		if (!$schema->hasTable('tripbook_trip_expenses')) {
			$table = $schema->createTable('tripbook_trip_expenses');
			SyncTableColumns::add($table);
			$table->addColumn('trip_id', Types::STRING, ['notnull' => true, 'length' => 36]);
			$table->addColumn('category', Types::STRING, ['notnull' => true, 'length' => 24, 'default' => 'other']);
			$table->addColumn('title', Types::STRING, ['notnull' => true, 'length' => 200]);
			$table->addColumn('amount', Types::FLOAT, ['notnull' => true]);
			$table->addColumn('currency', Types::STRING, ['notnull' => true, 'length' => 3]);
			$table->addColumn('expense_date', Types::STRING, ['notnull' => false, 'length' => 10]);
			$table->addColumn('notes', Types::TEXT, ['notnull' => false]);
			$table->addColumn('booking_id', Types::STRING, ['notnull' => false, 'length' => 36]);
			$table->addColumn('file_ids', Types::TEXT, ['notnull' => true]);
			$table->addColumn('position', Types::INTEGER, ['notnull' => true, 'default' => 0]);
			$table->setPrimaryKey(['id']);
			$table->addIndex(['user_id', 'version'], 'tripbook_expenses_uv');
			$table->addIndex(['user_id', 'trip_id'], 'tripbook_expenses_trip');
			$changed = true;
		}

		return $changed ? $schema : null;
	}
}
