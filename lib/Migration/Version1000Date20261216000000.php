<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\Attributes\AddColumn;
use OCP\Migration\Attributes\AddIndex;
use OCP\Migration\Attributes\ColumnType;
use OCP\Migration\Attributes\IndexType;
use OCP\Migration\Attributes\ModifyColumn;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Allows trip photos to reference external photo servers (such as Immich) without copying image
 * files into Nextcloud Files: `file_id` becomes nullable and `external_source` / `external_id`
 * store the external asset reference.
 *
 * @psalm-suppress UnusedClass discovered by the migration service
 */
#[ModifyColumn(table: 'tripbook_trip_photos', name: 'file_id', type: ColumnType::BIGINT, description: 'Nullable for externally hosted trip photos (e.g. Immich)')]
#[AddColumn(table: 'tripbook_trip_photos', name: 'external_source', type: ColumnType::STRING, description: 'External photo provider key (e.g. immich), null for Nextcloud Files')]
#[AddColumn(table: 'tripbook_trip_photos', name: 'external_id', type: ColumnType::STRING, description: 'Asset identifier on the external photo provider')]
#[AddIndex(table: 'tripbook_trip_photos', type: IndexType::INDEX, description: 'Deduplicate external photos imported into a trip')]
class Version1000Date20261216000000 extends SimpleMigrationStep {
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		if (!$schema->hasTable('tripbook_trip_photos')) {
			return null;
		}
		$table = $schema->getTable('tripbook_trip_photos');
		$changed = false;

		if ($table->hasColumn('file_id') && $table->getColumn('file_id')->getNotnull()) {
			$table->getColumn('file_id')->setNotnull(false);
			$changed = true;
		}
		if (!$table->hasColumn('external_source')) {
			$table->addColumn('external_source', Types::STRING, ['notnull' => false, 'length' => 32]);
			$changed = true;
		}
		if (!$table->hasColumn('external_id')) {
			$table->addColumn('external_id', Types::STRING, ['notnull' => false, 'length' => 128]);
			$changed = true;
		}
		if (!$table->hasIndex('tripbook_tphotos_ext')) {
			$table->addIndex(['trip_id', 'external_source', 'external_id'], 'tripbook_tphotos_ext');
			$changed = true;
		}

		return $changed ? $schema : null;
	}
}
