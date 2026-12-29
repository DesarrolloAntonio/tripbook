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
 * Adds server-internal `synced_album_key` on `tripbook_trip_photos` so Tripbook remembers
 * which linked album a photo was already confirmed in and does not re-add photos that the
 * user intentionally removed from that album.
 *
 * @psalm-suppress UnusedClass discovered by the migration service
 */
#[AddColumn(table: 'tripbook_trip_photos', name: 'synced_album_key', type: ColumnType::STRING, description: 'Linked album key where this photo was confirmed present')]
class Version1000Date20261231120000 extends SimpleMigrationStep {
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		if (!$schema->hasTable('tripbook_trip_photos')) {
			return null;
		}
		$table = $schema->getTable('tripbook_trip_photos');
		if ($table->hasColumn('synced_album_key')) {
			return null;
		}
		$table->addColumn('synced_album_key', Types::STRING, ['notnull' => false, 'length' => 300]);
		return $schema;
	}
}
