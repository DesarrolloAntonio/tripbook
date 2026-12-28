<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\DB\Schema\ColumnType as SchemaColumnType;
use OCP\DB\Types;
use OCP\IDBConnection;
use OCP\Migration\Attributes\AddColumn;
use OCP\Migration\Attributes\ColumnType;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Adds sync columns (`version`, `field_versions`, `deleted`, `updated_at`) and version indexes
 * to checklist items, checklist templates and trip bookings, plus `end_location` on bookings.
 *
 * @psalm-suppress UnusedClass discovered by the migration service
 */
#[AddColumn(table: 'tripbook_trip_checklists', name: 'version', type: ColumnType::BIGINT, description: 'Sync version of the checklist item')]
#[AddColumn(table: 'tripbook_trip_checklists', name: 'field_versions', type: ColumnType::JSON, description: 'Per-field version map for conflict detection')]
#[AddColumn(table: 'tripbook_trip_checklists', name: 'deleted', type: ColumnType::BOOLEAN, description: 'Tombstone marker for sync')]
#[AddColumn(table: 'tripbook_trip_checklists', name: 'updated_at', type: ColumnType::DATETIME, description: 'Last update timestamp')]
#[AddColumn(table: 'tripbook_checklist_templates', name: 'version', type: ColumnType::BIGINT, description: 'Sync version of the checklist template')]
#[AddColumn(table: 'tripbook_checklist_templates', name: 'field_versions', type: ColumnType::JSON, description: 'Per-field version map for conflict detection')]
#[AddColumn(table: 'tripbook_checklist_templates', name: 'deleted', type: ColumnType::BOOLEAN, description: 'Tombstone marker for sync')]
#[AddColumn(table: 'tripbook_checklist_templates', name: 'updated_at', type: ColumnType::DATETIME, description: 'Last update timestamp')]
#[AddColumn(table: 'tripbook_trip_bookings', name: 'version', type: ColumnType::BIGINT, description: 'Sync version of the booking')]
#[AddColumn(table: 'tripbook_trip_bookings', name: 'field_versions', type: ColumnType::JSON, description: 'Per-field version map for conflict detection')]
#[AddColumn(table: 'tripbook_trip_bookings', name: 'deleted', type: ColumnType::BOOLEAN, description: 'Tombstone marker for sync')]
#[AddColumn(table: 'tripbook_trip_bookings', name: 'end_location', type: ColumnType::STRING, description: 'Arrival or drop-off location of the booking')]
class Version1000Date20261230000000 extends SimpleMigrationStep {
	private const array SYNC_TABLES = [
		'tripbook_trip_checklists' => 'tripbook_checklists_uv',
		'tripbook_checklist_templates' => 'tripbook_chktpl_uv',
		'tripbook_trip_bookings' => 'tripbook_bookings_uv',
	];

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly ?IDBConnection $connection = null,
	) {
	}

	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		$changed = false;

		foreach (self::SYNC_TABLES as $tableName => $indexName) {
			if (!$schema->hasTable($tableName)) {
				continue;
			}
			$table = $schema->getTable($tableName);
			if (!$table->hasColumn('version')) {
				$table->addColumn('version', Types::BIGINT, ['notnull' => true, 'default' => 0]);
				$changed = true;
			}
			if (!$table->hasColumn('field_versions')) {
				$table->addColumn('field_versions', SchemaColumnType::Json, ['notnull' => false]);
				$changed = true;
			}
			if (!$table->hasColumn('deleted')) {
				// Nextcloud requires boolean columns to be nullable (Oracle cannot store false in NOT NULL).
				$table->addColumn('deleted', Types::BOOLEAN, ['notnull' => false, 'default' => false]);
				$changed = true;
			}
			if (!$table->hasColumn('updated_at')) {
				$table->addColumn('updated_at', Types::DATETIME_IMMUTABLE, ['notnull' => false]);
				$changed = true;
			}
			if (!$table->hasIndex($indexName)) {
				$table->addIndex(['user_id', 'version'], $indexName);
				$changed = true;
			}
		}

		if ($schema->hasTable('tripbook_trip_bookings')) {
			$bookings = $schema->getTable('tripbook_trip_bookings');
			if (!$bookings->hasColumn('end_location')) {
				$bookings->addColumn('end_location', Types::STRING, ['notnull' => false, 'length' => 255]);
				$changed = true;
			}
		}

		return $changed ? $schema : null;
	}

	#[\Override]
	public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		if ($this->connection === null) {
			return;
		}
		$schema = $schemaClosure();
		if (!$schema->hasTable('tripbook_users')) {
			return;
		}

		foreach (array_keys(self::SYNC_TABLES) as $tableName) {
			if (!$schema->hasTable($tableName)) {
				continue;
			}
			$table = $schema->getTable($tableName);
			if (!$table->hasColumn('field_versions') || !$table->hasColumn('version')) {
				continue;
			}
			$this->backfillTable($tableName);
		}
	}

	/**
	 * Backfills pre-existing rows created before sync columns existed so ORM hydration and
	 * `/sync/pull` never see NULL `field_versions` / `updated_at` or `version = 0`.
	 */
	private function backfillTable(string $tableName): void {
		$conn = $this->connection;
		if ($conn === null) {
			return;
		}

		$qb = $conn->getQueryBuilder();
		$qb->update($tableName)
			->set('field_versions', $qb->createNamedParameter('{}'))
			->where($qb->expr()->isNull('field_versions'))
			->executeStatement();

		$qb = $conn->getQueryBuilder();
		$qb->update($tableName)
			->set('deleted', $qb->createNamedParameter(false, IQueryBuilder::PARAM_BOOL))
			->where($qb->expr()->isNull('deleted'))
			->executeStatement();

		// Use column reference for updated_at = created_at without literal quoting.
		$conn->executeStatement(
			'UPDATE `*PREFIX*' . $tableName . '` SET `updated_at` = `created_at` WHERE `updated_at` IS NULL'
		);

		$qb = $conn->getQueryBuilder();
		$qb->selectDistinct('user_id')
			->from($tableName)
			->where($qb->expr()->eq('version', $qb->createNamedParameter(0, IQueryBuilder::PARAM_INT)));
		$result = $qb->executeQuery();
		/** @var list<string> $users */
		$users = $result->fetchFirstColumn();
		$result->closeCursor();

		foreach ($users as $userId) {
			$newVersion = $this->bumpUserVersion($conn, $userId);
			$qb = $conn->getQueryBuilder();
			$qb->update($tableName)
				->set('version', $qb->createNamedParameter($newVersion, IQueryBuilder::PARAM_INT))
				->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
				->andWhere($qb->expr()->eq('version', $qb->createNamedParameter(0, IQueryBuilder::PARAM_INT)))
				->executeStatement();
		}
	}

	private function bumpUserVersion(IDBConnection $conn, string $userId): int {
		$qb = $conn->getQueryBuilder();
		$qb->select('version')
			->from('tripbook_users')
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)));
		$result = $qb->executeQuery();
		/** @var int|string|false $existing */
		$existing = $result->fetchOne();
		$result->closeCursor();

		if ($existing === false) {
			$qb = $conn->getQueryBuilder();
			$qb->insert('tripbook_users')
				->values([
					'user_id' => $qb->createNamedParameter($userId),
					'version' => $qb->createNamedParameter(1, IQueryBuilder::PARAM_INT),
					'purged_version' => $qb->createNamedParameter(0, IQueryBuilder::PARAM_INT),
				])
				->executeStatement();
			return 1;
		}

		$next = (int)$existing + 1;
		$qb = $conn->getQueryBuilder();
		$qb->update('tripbook_users')
			->set('version', $qb->createNamedParameter($next, IQueryBuilder::PARAM_INT))
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->executeStatement();
		return $next;
	}
}
