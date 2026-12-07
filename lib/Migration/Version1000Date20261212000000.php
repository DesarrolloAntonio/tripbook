<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Schema\ColumnType as SchemaColumnType;
use OCP\DB\Types;
use OCP\Migration\Attributes\AddColumn;
use OCP\Migration\Attributes\ColumnType;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Markdown notes for each day of a trip, and note plus optional date for each stop.
 *
 * @psalm-suppress UnusedClass discovered by the migration service
 */
#[AddColumn(table: 'tripbook_trips', name: 'day_notes', type: ColumnType::JSON, description: 'Markdown notes keyed by YYYY-MM-DD day')]
#[AddColumn(table: 'tripbook_stops', name: 'note', type: ColumnType::TEXT, description: 'Markdown note for the stop')]
#[AddColumn(table: 'tripbook_stops', name: 'stop_date', type: ColumnType::STRING, description: 'Calendar date YYYY-MM-DD for a stop without photos')]
class Version1000Date20261212000000 extends SimpleMigrationStep {
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		$trips = $schema->getTable('tripbook_trips');
		$stops = $schema->getTable('tripbook_stops');
		$changed = false;
		if (!$trips->hasColumn('day_notes')) {
			$trips->addColumn('day_notes', SchemaColumnType::Json, ['notnull' => false]);
			$changed = true;
		}
		if (!$stops->hasColumn('note')) {
			$stops->addColumn('note', Types::TEXT, ['notnull' => false]);
			$changed = true;
		}
		if (!$stops->hasColumn('stop_date')) {
			$stops->addColumn('stop_date', Types::STRING, ['notnull' => false, 'length' => 10]);
			$changed = true;
		}
		return $changed ? $schema : null;
	}
}
