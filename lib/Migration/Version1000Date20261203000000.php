<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Viajes contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Viajes\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\Attributes\AddIndex;
use OCP\Migration\Attributes\IndexType;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Pull reads the travel rows of a user by version like every other synced table.
 *
 * @psalm-suppress UnusedClass discovered by the migration service
 */
#[AddIndex(table: 'viajes_travel', type: IndexType::INDEX, description: 'Pull reads travel rows by (user_id, version)')]
class Version1000Date20261203000000 extends SimpleMigrationStep {
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		if (!$schema->hasTable('viajes_travel')) {
			return null;
		}
		$table = $schema->getTable('viajes_travel');
		if ($table->hasIndex('viajes_travel_uv')) {
			return null;
		}
		$table->addIndex(['user_id', 'version'], 'viajes_travel_uv');
		return $schema;
	}
}
