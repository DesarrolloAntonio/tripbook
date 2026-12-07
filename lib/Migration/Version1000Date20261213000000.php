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
 * Optional coordinates and within-day order for planned stops without photos.
 *
 * @psalm-suppress UnusedClass discovered by the migration service
 */
#[AddColumn(table: 'tripbook_stops', name: 'latitude', type: ColumnType::FLOAT, description: 'Latitude for a stop placed without photos')]
#[AddColumn(table: 'tripbook_stops', name: 'longitude', type: ColumnType::FLOAT, description: 'Longitude for a stop placed without photos')]
#[AddColumn(table: 'tripbook_stops', name: 'position', type: ColumnType::INTEGER, description: 'Manual order of the stop within its day')]
class Version1000Date20261213000000 extends SimpleMigrationStep {
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		$stops = $schema->getTable('tripbook_stops');
		$changed = false;
		if (!$stops->hasColumn('latitude')) {
			$stops->addColumn('latitude', Types::FLOAT, ['notnull' => false]);
			$changed = true;
		}
		if (!$stops->hasColumn('longitude')) {
			$stops->addColumn('longitude', Types::FLOAT, ['notnull' => false]);
			$changed = true;
		}
		if (!$stops->hasColumn('position')) {
			$stops->addColumn('position', Types::INTEGER, ['notnull' => false]);
			$changed = true;
		}
		return $changed ? $schema : null;
	}
}
