<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\Attributes\AddIndex;
use OCP\Migration\Attributes\IndexType;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Adds composite indexes for place filtering/sorting (`category`, `status`, `updated_at`) and
 * tombstone/stale-client purge sweeps (`deleted`, `updated_at` on syncable tables; `last_seen` on
 * `tripbook_clients`).
 *
 * @psalm-suppress UnusedClass discovered by the migration service
 */
#[AddIndex(table: 'tripbook_places', type: IndexType::INDEX, description: 'Filter/count live places by category')]
#[AddIndex(table: 'tripbook_places', type: IndexType::INDEX, description: 'Filter/count live places by status')]
#[AddIndex(table: 'tripbook_places', type: IndexType::INDEX, description: 'Page live places ordered by updated_at')]
#[AddIndex(table: 'tripbook_places', type: IndexType::INDEX, description: 'Daily tombstone purge sweep on places')]
#[AddIndex(table: 'tripbook_collections', type: IndexType::INDEX, description: 'Daily tombstone purge sweep on collections')]
#[AddIndex(table: 'tripbook_memberships', type: IndexType::INDEX, description: 'Daily tombstone purge sweep on memberships')]
#[AddIndex(table: 'tripbook_photos', type: IndexType::INDEX, description: 'Daily tombstone purge sweep on photos')]
#[AddIndex(table: 'tripbook_categories', type: IndexType::INDEX, description: 'Daily tombstone purge sweep on categories')]
#[AddIndex(table: 'tripbook_trips', type: IndexType::INDEX, description: 'Daily tombstone purge sweep on trips')]
#[AddIndex(table: 'tripbook_trip_photos', type: IndexType::INDEX, description: 'Daily tombstone purge sweep on trip photos')]
#[AddIndex(table: 'tripbook_stops', type: IndexType::INDEX, description: 'Daily tombstone purge sweep on stops')]
#[AddIndex(table: 'tripbook_clients', type: IndexType::INDEX, description: 'Daily stale sync client purge sweep')]
class Version1000Date20261215000000 extends SimpleMigrationStep {
	/** @var array<string, list<array{name: string, columns: list<string>}>> */
	private const array INDEXES = [
		'tripbook_places' => [
			['name' => 'tripbook_places_cat', 'columns' => ['user_id', 'deleted', 'category']],
			['name' => 'tripbook_places_status', 'columns' => ['user_id', 'deleted', 'status']],
			['name' => 'tripbook_places_upd', 'columns' => ['user_id', 'deleted', 'updated_at']],
			['name' => 'tripbook_places_purge', 'columns' => ['deleted', 'updated_at']],
		],
		'tripbook_collections' => [
			['name' => 'tripbook_colls_purge', 'columns' => ['deleted', 'updated_at']],
		],
		'tripbook_memberships' => [
			['name' => 'tripbook_membs_purge', 'columns' => ['deleted', 'updated_at']],
		],
		'tripbook_photos' => [
			['name' => 'tripbook_photos_purge', 'columns' => ['deleted', 'updated_at']],
		],
		'tripbook_categories' => [
			['name' => 'tripbook_cats_purge', 'columns' => ['deleted', 'updated_at']],
		],
		'tripbook_trips' => [
			['name' => 'tripbook_trips_purge', 'columns' => ['deleted', 'updated_at']],
		],
		'tripbook_trip_photos' => [
			['name' => 'tripbook_tphotos_purge', 'columns' => ['deleted', 'updated_at']],
		],
		'tripbook_stops' => [
			['name' => 'tripbook_stops_purge', 'columns' => ['deleted', 'updated_at']],
		],
		'tripbook_clients' => [
			['name' => 'tripbook_clients_seen', 'columns' => ['last_seen']],
		],
	];

	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		$changed = false;

		foreach (self::INDEXES as $tableName => $indexes) {
			if (!$schema->hasTable($tableName)) {
				continue;
			}
			$table = $schema->getTable($tableName);
			foreach ($indexes as $index) {
				if ($table->hasIndex($index['name'])) {
					continue;
				}
				$table->addIndex($index['columns'], $index['name']);
				$changed = true;
			}
		}

		return $changed ? $schema : null;
	}
}
