<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Integration\Reference;

use OCA\Tripbook\Reference\TripReferenceProvider;
use OCA\Tripbook\Reference\TripReferences;
use OCA\Tripbook\Service\PlaceLinks;
use OCA\Tripbook\Sync\AfterCommit;
use OCA\Tripbook\Sync\EntityWriter;
use OCA\Tripbook\Sync\Mutation;
use OCA\Tripbook\Sync\Uuid;
use OCA\Tripbook\Tests\Integration\TripPhotoRows;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use OCP\Server;
use PHPUnit\Framework\TestCase;

final class TripReferenceProviderTest extends TestCase {
	private const array TABLES = ['tripbook_trip_photos', 'tripbook_stops', 'tripbook_trip_shares', 'tripbook_trips', 'tripbook_users'];

	private IDBConnection $connection;
	private EntityWriter $writer;
	private PlaceLinks $links;
	private TripReferenceProvider $provider;
	private IUserSession $session;
	private IUser $user;
	private IUser $otherUser;

	protected function setUp(): void {
		$this->connection = Server::get(IDBConnection::class);
		$this->writer = Server::get(EntityWriter::class);
		$this->links = Server::get(PlaceLinks::class);
		$this->provider = Server::get(TripReferenceProvider::class);
		$this->session = Server::get(IUserSession::class);
		$suffix = bin2hex(random_bytes(6));
		$users = Server::get(IUserManager::class);
		$this->user = $users->createUser('trip-ref-' . $suffix, 'Pw-' . bin2hex(random_bytes(16))) ?: self::fail('user not created');
		$this->otherUser = $users->createUser('trip-ref-other-' . $suffix, 'Pw-' . bin2hex(random_bytes(16))) ?: self::fail('user not created');
	}

	protected function tearDown(): void {
		$this->session->setUser(null);
		while ($this->connection->inTransaction()) {
			$this->connection->rollBack();
		}
		Server::get(AfterCommit::class)->discardSince(0);
		$uids = [$this->user->getUID(), $this->otherUser->getUID()];
		foreach (self::TABLES as $table) {
			$qb = $this->connection->getQueryBuilder();
			$qb->delete($table)
				->where($qb->expr()->in('user_id', $qb->createNamedParameter($uids, IQueryBuilder::PARAM_STR_ARRAY)))
				->executeStatement();
		}
		foreach ([$this->user, $this->otherUser] as $user) {
			$user->delete();
		}
	}

	public function testMatchesAndResolvesOwnTripLinksAndHidesOthers(): void {
		$tripId = Uuid::v7();
		$this->writer->apply($this->user->getUID(), new Mutation('trip', $tripId, 'upsert', null, [
			'name' => 'Iceland Ring Road',
			'startDate' => '2026-08-12',
			'endDate' => '2026-08-19',
		]));
		$this->writer->apply($this->user->getUID(), new Mutation('stop', Uuid::v7(), 'upsert', null, [
			'tripId' => $tripId,
			'name' => 'Gullfoss',
		]));
		$photoId = TripPhotoRows::insert($this->user->getUID(), $tripId, 42, '2026-08-12T10:00:00', 64.3, -20.1);

		$url = $this->links->trip($tripId);
		$this->assertTrue($this->provider->matchReference($url));
		$this->assertFalse($this->provider->matchReference('https://example.org/apps/tripbook/trip/' . $tripId));
		$this->assertSame(['tripbook_trips'], $this->provider->getSupportedSearchProviderIds());

		$this->session->setUser($this->user);
		$resolved = $this->provider->resolveReference($url);
		$this->assertNotNull($resolved);
		$this->assertSame('Iceland Ring Road', $resolved->getTitle());
		$this->assertSame(TripReferences::RICH_OBJECT_TYPE, $resolved->getRichObjectType());
		$rich = $resolved->getRichObject();
		$this->assertSame('2026-08-12 – 2026-08-19', $rich['dateRange']);
		$this->assertSame(1, $rich['stopCount']);
		$this->assertSame(1, $rich['photoCount']);
		$this->assertFalse($rich['planned']);
		$this->assertStringContainsString('/trip-photos/' . $photoId . '/preview', (string)$rich['coverUrl']);

		$this->session->setUser($this->otherUser);
		$this->assertNull($this->provider->resolveReference($url));
	}
}
