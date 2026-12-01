<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Migration;

use OCP\DB\Schema\ColumnType;
use OCP\DB\Schema\ITable;
use OCP\DB\Types;

/**
 * The columns every syncable table has (Db\SyncColumns), for the migrations that create one.
 */
final class SyncTableColumns {
	public static function add(ITable $table): void {
		$table->addColumn('id', Types::STRING, ['notnull' => true, 'length' => 36]);
		$table->addColumn('user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
		$table->addColumn('version', Types::BIGINT, ['notnull' => true, 'default' => 0]);
		$table->addColumn('field_versions', ColumnType::Json, ['notnull' => true]);
		// Nextcloud requires boolean columns to be nullable (Oracle cannot store false in NOT NULL).
		$table->addColumn('deleted', Types::BOOLEAN, ['notnull' => false, 'default' => false]);
		$table->addColumn('created_at', Types::DATETIME_IMMUTABLE, ['notnull' => true]);
		$table->addColumn('updated_at', Types::DATETIME_IMMUTABLE, ['notnull' => true]);
	}
}
