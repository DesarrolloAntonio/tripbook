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
 * The result of every handled push mutation, so that a client that lost a response gets the
 * original result again when it resends the mutation. Kept for 30 days.
 *
 * @psalm-suppress UnusedClass discovered by the migration service
 */
#[CreateTable(table: 'tripbook_push_results', description: 'Result of each handled push mutation, replayed on resend')]
class Version1000Date20261204000000 extends SimpleMigrationStep {
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		if ($schema->hasTable('tripbook_push_results')) {
			return null;
		}

		$table = $schema->createTable('tripbook_push_results');
		$table->addColumn('client_id', Types::STRING, ['notnull' => true, 'length' => 36]);
		$table->addColumn('mutation_id', Types::BIGINT, ['notnull' => true]);
		$table->addColumn('user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
		$table->addColumn('result', Types::TEXT, ['notnull' => false]);
		$table->addColumn('created_at', Types::DATETIME_IMMUTABLE, ['notnull' => true]);
		$table->setPrimaryKey(['client_id', 'mutation_id']);
		$table->addIndex(['user_id'], 'tripbook_pushres_user');
		$table->addIndex(['created_at'], 'tripbook_pushres_created');
		return $schema;
	}
}
