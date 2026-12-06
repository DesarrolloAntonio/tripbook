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
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * The place a stop was at, and what the user decided about it.
 *
 * @psalm-suppress UnusedClass discovered by the migration service
 */
#[AddColumn(table: 'tripbook_stops', name: 'place_id', type: ColumnType::STRING, description: 'Place the stop was at')]
#[AddColumn(table: 'tripbook_stops', name: 'place_match', type: ColumnType::STRING, description: 'Whether the user confirmed or rejected the place')]
class Version1000Date20261210000000 extends SimpleMigrationStep {
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		$stops = $schema->getTable('tripbook_stops');
		if ($stops->hasColumn('place_id')) {
			return null;
		}
		$stops->addColumn('place_id', Types::STRING, ['notnull' => false, 'length' => 36]);
		$stops->addColumn('place_match', Types::STRING, ['notnull' => false, 'length' => 16]);
		$stops->addIndex(['user_id', 'place_id'], 'tripbook_stops_place');
		return $schema;
	}
}
