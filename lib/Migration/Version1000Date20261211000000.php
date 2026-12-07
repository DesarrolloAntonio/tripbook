<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Migration;

use Closure;
use OCA\Tripbook\Db\UserState;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\Attributes\AddColumn;
use OCP\Migration\Attributes\ColumnType;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * The setting of how near a place must be to a stop of a trip to be suggested as its place.
 *
 * @psalm-suppress UnusedClass discovered by the migration service
 */
#[AddColumn(table: 'tripbook_users', name: 'match_radius_m', type: ColumnType::INTEGER, description: 'Metres within which a place is suggested for a stop')]
class Version1000Date20261211000000 extends SimpleMigrationStep {
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		$users = $schema->getTable('tripbook_users');
		if ($users->hasColumn('match_radius_m')) {
			return null;
		}
		$users->addColumn('match_radius_m', Types::INTEGER, ['notnull' => true, 'default' => UserState::MATCH_RADIUS_DEFAULT]);
		return $schema;
	}
}
