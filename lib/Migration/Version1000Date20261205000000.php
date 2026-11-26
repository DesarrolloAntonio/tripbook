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
 * Where a photo comes from: who to credit and the page it was taken from.
 *
 * @psalm-suppress UnusedClass discovered by the migration service
 */
#[AddColumn(table: 'tripbook_photos', name: 'attribution', type: ColumnType::STRING, description: 'Credit line of the photo')]
#[AddColumn(table: 'tripbook_photos', name: 'source_url', type: ColumnType::STRING, description: 'Page the photo was taken from')]
class Version1000Date20261205000000 extends SimpleMigrationStep {
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		if (!$schema->hasTable('tripbook_photos')) {
			return null;
		}
		$table = $schema->getTable('tripbook_photos');
		if ($table->hasColumn('attribution')) {
			return null;
		}
		$table->addColumn('attribution', Types::STRING, ['notnull' => false, 'length' => 512]);
		$table->addColumn('source_url', Types::STRING, ['notnull' => false, 'length' => 2048]);
		return $schema;
	}
}
