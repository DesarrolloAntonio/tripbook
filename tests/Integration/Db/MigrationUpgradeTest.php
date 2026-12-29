<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Integration\Db;

use OC\DB\Connection;
use OC\DB\ConnectionFactory;
use OC\DB\MigrationService;
use OC\SystemConfig;
use OCA\Tripbook\AppInfo\Application;
use OCP\Migration\IOutput;
use OCP\Server;
use PHPUnit\Framework\TestCase;

/**
 * The migrations as an upgrade goes through them: one after the other, over tables that hold
 * rows. They run on a database of their own (an SQLite file, where changing a column or an
 * index rebuilds the table and copies its rows), never on the tables of the instance.
 */
final class MigrationUpgradeTest extends TestCase {
	private const string FIRST_SCHEMA = '1000Date20261201000000';
	private const string MEMBERSHIP_PAIRS_NOT_UNIQUE = '1000Date20261202000000';
	private const string BEFORE_CUSTOM_CATEGORIES = '1000Date20261206000000';
	private const string CUSTOM_CATEGORIES = '1000Date20261207000000';
	private const array SYNC_COLUMNS = ['user_id' => 'ana', 'version' => 3, 'field_versions' => '{}', 'deleted' => 0, 'created_at' => '2026-12-01 10:00:00', 'updated_at' => '2026-12-01 10:00:00'];
	private const string CATEGORY_ID = '019b0000-0000-7000-8000-000000000001';

	private string $file;
	private Connection $database;
	private MigrationService $migrations;

	protected function setUp(): void {
		if (!extension_loaded('pdo_sqlite')) {
			$this->markTestSkipped('needs pdo_sqlite for its own database');
		}
		$this->file = tempnam(sys_get_temp_dir(), 'tripbook-upgrade-') . '.db';
		$this->database = (new ConnectionFactory(Server::get(SystemConfig::class)))->getConnection('sqlite3', ['path' => $this->file, 'tablePrefix' => 'oc_']);
		$this->migrations = new MigrationService(Application::APP_ID, $this->database, $this->createMock(IOutput::class));
	}

	protected function tearDown(): void {
		if (isset($this->database)) {
			$this->database->close();
			unlink($this->file);
		}
	}

	/** @param array<string, string|int|null> $row */
	private function insert(string $table, array $row): void {
		$this->database->insert('oc_tripbook_' . $table, $row);
	}

	/** @return list<array<string, mixed>> */
	private function rows(string $table): array {
		return $this->database->executeQuery('SELECT * FROM oc_tripbook_' . $table . ' ORDER BY id')->fetchAllAssociative();
	}

	private function insertPlace(string $id, string $category): void {
		$this->insert('places', ['id' => $id, 'name' => 'Lake', 'category' => $category, 'status' => 'planned', 'tags' => '["water"]', ...self::SYNC_COLUMNS]);
	}

	private function insertMembership(string $id, bool $deleted): void {
		$this->insert('memberships', ['id' => $id, 'place_id' => 'p1', 'collection_id' => 'c1', ...self::SYNC_COLUMNS, 'deleted' => (int)$deleted]);
	}

	public function testAPairOfPlaceAndCollectionMayBeStoredAgainOnceTheUpgradeDroppedItsUniqueIndex(): void {
		$this->migrations->migrate(self::FIRST_SCHEMA);
		$this->insertMembership('m1', true);

		$this->migrations->migrate(self::MEMBERSHIP_PAIRS_NOT_UNIQUE);
		$this->insertMembership('m2', false);

		$this->assertSame(['m1', 'm2'], array_column($this->rows('memberships'), 'id'), 'the tombstone was kept and its pair is live again next to it');
	}

	public function testPlacesKeepTheirCategoryWhenItsColumnIsWidenedForTheIdOfACustomOne(): void {
		$this->migrations->migrate(self::BEFORE_CUSTOM_CATEGORIES);
		$this->insertPlace('p1', 'hotel');
		$before = $this->rows('places');

		$this->migrations->migrate(self::CUSTOM_CATEGORIES);
		$this->insertPlace('p2', self::CATEGORY_ID);

		$this->assertSame([...$before[0], 'category' => 'hotel'], array_intersect_key($this->rows('places')[0], $before[0]));
		$this->assertSame(self::CATEGORY_ID, $this->rows('places')[1]['category']);
		$this->assertSame([], $this->rows('categories'));
	}

	public function testRowsOfTheFirstSchemaAreThereAfterEveryLaterMigration(): void {
		$this->migrations->migrate(self::FIRST_SCHEMA);
		$this->insertPlace('p1', 'hotel');
		$this->insert('collections', ['id' => 'c1', 'name' => 'North', ...self::SYNC_COLUMNS]);
		$this->insertMembership('m1', false);
		$this->insert('photos', ['id' => 'f1', 'place_id' => 'p1', 'position' => 0, 'file_id' => 7, ...self::SYNC_COLUMNS]);
		$this->insert('users', ['user_id' => 'ana', 'version' => 3, 'purged_version' => 0]);

		$this->migrations->migrate();

		foreach (['places' => 'Lake', 'collections' => 'North'] as $table => $name) {
			$this->assertSame([$name], array_column($this->rows($table), 'name'), $table);
		}
		$this->assertSame(['p1'], array_column($this->rows('memberships'), 'place_id'));
		$this->assertSame([7], array_map(intval(...), array_column($this->rows('photos'), 'file_id')));
		$this->assertSame([3], array_map(intval(...), array_column($this->database->executeQuery('SELECT version FROM oc_tripbook_users')->fetchAllAssociative(), 'version')));

		$schema = $this->database->createSchema();
		$expectedIndexes = [
			'tripbook_places' => ['tripbook_places_cat', 'tripbook_places_status', 'tripbook_places_upd', 'tripbook_places_purge'],
			'tripbook_collections' => ['tripbook_colls_purge'],
			'tripbook_memberships' => ['tripbook_membs_purge'],
			'tripbook_photos' => ['tripbook_photos_purge'],
			'tripbook_categories' => ['tripbook_cats_purge'],
			'tripbook_trips' => ['tripbook_trips_purge'],
			'tripbook_trip_photos' => ['tripbook_tphotos_purge'],
			'tripbook_stops' => ['tripbook_stops_purge'],
			'tripbook_clients' => ['tripbook_clients_seen'],
		];
		foreach ($expectedIndexes as $table => $indexes) {
			$tableSchema = $schema->getTable('oc_' . $table);
			foreach ($indexes as $index) {
				$this->assertTrue($tableSchema->hasIndex($index), sprintf('Expected index %s on %s', $index, $table));
			}
		}

		$tripPhotos = $schema->getTable('oc_tripbook_trip_photos');
		$this->assertFalse($tripPhotos->getColumn('file_id')->getNotnull());
		$this->assertTrue($tripPhotos->hasColumn('external_source'));
		$this->assertTrue($tripPhotos->hasColumn('external_id'));
		$this->assertTrue($tripPhotos->hasColumn('synced_album_key'));
		$this->assertFalse($tripPhotos->getColumn('synced_album_key')->getNotnull());
		$this->assertTrue($tripPhotos->hasIndex('tripbook_tphotos_ext'));

		$tripRoutes = $schema->getTable('oc_tripbook_trip_routes');
		$this->assertTrue($tripRoutes->hasColumn('user_id'));
		$this->assertTrue($tripRoutes->hasColumn('trip_id'));
		$this->assertTrue($tripRoutes->hasColumn('scope'));
		$this->assertTrue($tripRoutes->hasColumn('points_hash'));
		$this->assertTrue($tripRoutes->hasColumn('distance_m'));
		$this->assertTrue($tripRoutes->hasColumn('route'));
		$this->assertSame(['user_id', 'trip_id', 'scope'], $tripRoutes->getPrimaryKey()?->getColumns());

		$checklists = $schema->getTable('oc_tripbook_trip_checklists');
		$this->assertTrue($checklists->hasColumn('trip_id'));
		$this->assertTrue($checklists->hasColumn('category'));
		$this->assertTrue($checklists->hasColumn('label'));
		$this->assertTrue($checklists->hasColumn('quantity'));
		$this->assertTrue($checklists->hasColumn('checked'));
		$this->assertTrue($checklists->hasColumn('version'));
		$this->assertTrue($checklists->hasColumn('field_versions'));
		$this->assertTrue($checklists->hasColumn('deleted'));
		$this->assertTrue($checklists->hasColumn('updated_at'));
		$this->assertTrue($checklists->hasIndex('tripbook_checklists_trip'));
		$this->assertTrue($checklists->hasIndex('tripbook_checklists_uv'));

		$templates = $schema->getTable('oc_tripbook_checklist_templates');
		$this->assertTrue($templates->hasColumn('name'));
		$this->assertTrue($templates->hasColumn('items'));
		$this->assertTrue($templates->hasColumn('version'));
		$this->assertTrue($templates->hasColumn('field_versions'));
		$this->assertTrue($templates->hasColumn('deleted'));
		$this->assertTrue($templates->hasColumn('updated_at'));
		$this->assertTrue($templates->hasIndex('tripbook_cktpl_user'));
		$this->assertTrue($templates->hasIndex('tripbook_chktpl_uv'));

		$bookings = $schema->getTable('oc_tripbook_trip_bookings');
		$this->assertTrue($bookings->hasColumn('kind'));
		$this->assertTrue($bookings->hasColumn('title'));
		$this->assertTrue($bookings->hasColumn('end_location'));
		$this->assertTrue($bookings->hasColumn('confirmation_code'));
		$this->assertTrue($bookings->hasColumn('file_ids'));
		$this->assertTrue($bookings->hasColumn('version'));
		$this->assertTrue($bookings->hasColumn('field_versions'));
		$this->assertTrue($bookings->hasColumn('deleted'));
		$this->assertTrue($bookings->hasIndex('tripbook_bookings_trip'));
		$this->assertTrue($bookings->hasIndex('tripbook_bookings_uv'));

		$tripsTable = $schema->getTable('oc_tripbook_trips');
		$this->assertTrue($tripsTable->hasColumn('budget_amount'));
		$this->assertTrue($tripsTable->hasColumn('budget_currency'));

		$expenses = $schema->getTable('oc_tripbook_trip_expenses');
		$this->assertTrue($expenses->hasColumn('trip_id'));
		$this->assertTrue($expenses->hasColumn('category'));
		$this->assertTrue($expenses->hasColumn('title'));
		$this->assertTrue($expenses->hasColumn('amount'));
		$this->assertTrue($expenses->hasColumn('currency'));
		$this->assertTrue($expenses->hasColumn('booking_id'));
		$this->assertTrue($expenses->hasColumn('file_ids'));
		$this->assertTrue($expenses->hasColumn('version'));
		$this->assertTrue($expenses->hasColumn('field_versions'));
		$this->assertTrue($expenses->hasColumn('deleted'));
		$this->assertTrue($expenses->hasIndex('tripbook_expenses_trip'));
		$this->assertTrue($expenses->hasIndex('tripbook_expenses_uv'));
	}
}
