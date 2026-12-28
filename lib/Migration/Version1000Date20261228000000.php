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
 * Adds per-trip checklists / packing lists and reusable user checklist templates.
 *
 * @psalm-suppress UnusedClass discovered by the migration service
 */
#[CreateTable(table: 'tripbook_trip_checklists', description: 'Packing list and checklist items for a trip')]
#[CreateTable(table: 'tripbook_checklist_templates', description: 'Reusable user-defined checklist templates')]
class Version1000Date20261228000000 extends SimpleMigrationStep {
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		$changed = false;

		if (!$schema->hasTable('tripbook_trip_checklists')) {
			$table = $schema->createTable('tripbook_trip_checklists');
			$table->addColumn('id', Types::STRING, ['notnull' => true, 'length' => 36]);
			$table->addColumn('user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
			$table->addColumn('trip_id', Types::STRING, ['notnull' => true, 'length' => 36]);
			$table->addColumn('category', Types::STRING, ['notnull' => true, 'length' => 64, 'default' => '']);
			$table->addColumn('label', Types::STRING, ['notnull' => true, 'length' => 255]);
			$table->addColumn('quantity', Types::INTEGER, ['notnull' => true, 'default' => 1]);
			$table->addColumn('checked', Types::BOOLEAN, ['notnull' => true, 'default' => false]);
			$table->addColumn('position', Types::INTEGER, ['notnull' => true, 'default' => 0]);
			$table->addColumn('created_at', Types::DATETIME, ['notnull' => true]);
			$table->setPrimaryKey(['id']);
			$table->addIndex(['user_id', 'trip_id'], 'tripbook_checklists_trip');
			$changed = true;
		}

		if (!$schema->hasTable('tripbook_checklist_templates')) {
			$templates = $schema->createTable('tripbook_checklist_templates');
			$templates->addColumn('id', Types::STRING, ['notnull' => true, 'length' => 36]);
			$templates->addColumn('user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
			$templates->addColumn('name', Types::STRING, ['notnull' => true, 'length' => 120]);
			$templates->addColumn('items', Types::TEXT, ['notnull' => true]);
			$templates->addColumn('created_at', Types::DATETIME, ['notnull' => true]);
			$templates->setPrimaryKey(['id']);
			$templates->addIndex(['user_id'], 'tripbook_cktpl_user');
			$changed = true;
		}

		return $changed ? $schema : null;
	}
}
