<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Integration\Dashboard;

use OCA\Tripbook\Dashboard\TripsWidget;
use OCA\Tripbook\Db\TripRepository;
use OCA\Tripbook\Sync\AfterCommit;
use OCA\Tripbook\Sync\EntityWriter;
use OCA\Tripbook\Sync\Mutation;
use OCA\Tripbook\Sync\Uuid;
use OCA\Tripbook\Sync\VersionClock;
use OCA\Tripbook\Tests\Integration\TripPhotoRows;
use OCP\Dashboard\Model\WidgetButton;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\Server;
use PHPUnit\Framework\TestCase;

final class TripsWidgetTest extends TestCase {
	private const array TABLES = ['tripbook_trip_photos', 'tripbook_stops', 'tripbook_trip_shares', 'tripbook_trips', 'tripbook_users'];

	private IDBConnection $connection;
	private EntityWriter $writer;
	private TripsWidget $widget;
	private string $userId;
	private string $otherUserId;

	protected function setUp(): void {
		$this->connection = Server::get(IDBConnection::class);
		$this->writer = Server::get(EntityWriter::class);
		$this->widget = Server::get(TripsWidget::class);
		$suffix = bin2hex(random_bytes(6));
		$this->userId = 'trip-widget-' . $suffix;
		$this->otherUserId = 'trip-widget-other-' . $suffix;
	}

	protected function tearDown(): void {
		while ($this->connection->inTransaction()) {
			$this->connection->rollBack();
		}
		Server::get(AfterCommit::class)->discardSince(0);
		foreach (self::TABLES as $table) {
			$qb = $this->connection->getQueryBuilder();
			$qb->delete($table)
				->where($qb->expr()->in('user_id', $qb->createNamedParameter([$this->userId, $this->otherUserId], IQueryBuilder::PARAM_STR_ARRAY)))
				->executeStatement();
		}
	}

	/** @param array<string, mixed> $fields */
	private function trip(string $name, array $fields = [], ?string $userId = null): string {
		$id = Uuid::v7();
		$owner = $userId ?? $this->userId;
		$result = $this->writer->apply($owner, new Mutation('trip', $id, 'upsert', null, ['name' => $name, ...$fields]));
		$this->assertSame('applied', $result->status, json_encode($result->server) ?: '');
		return $id;
	}

	/** @param array<string, mixed> $fields */
	private function stop(string $tripId, string $name, array $fields = []): string {
		$id = Uuid::v7();
		$result = $this->writer->apply($this->userId, new Mutation('stop', $id, 'upsert', null, ['tripId' => $tripId, 'name' => $name, ...$fields]));
		$this->assertSame('applied', $result->status, json_encode($result->server) ?: '');
		return $id;
	}

	/** @return list<string> */
	private function titles(?string $userId = null, int $limit = 10): array {
		return array_map(static fn ($item) => $item->getTitle(), $this->widget->getItemsV2($userId ?? $this->userId, null, $limit)->getItems());
	}

	public function testOrdersUpcomingSoonestFirstThenRecentPastThenUndated(): void {
		$today = new \DateTimeImmutable('today', new \DateTimeZone('UTC'));
		$ongoingStart = $today->modify('-1 day')->format('Y-m-d');
		$ongoingEnd = $today->modify('+2 days')->format('Y-m-d');
		$soon = $today->modify('+5 days')->format('Y-m-d');
		$later = $today->modify('+20 days')->format('Y-m-d');
		$recentPast = $today->modify('-5 days')->format('Y-m-d');
		$olderPast = $today->modify('-60 days')->format('Y-m-d');

		$this->trip('Later upcoming', ['startDate' => $later, 'endDate' => $later]);
		$undatedOld = $this->trip('Undated old');
		$this->trip('Older past', ['startDate' => $olderPast, 'endDate' => $olderPast]);
		$this->trip('Soon upcoming', ['startDate' => $soon, 'endDate' => $soon]);
		$this->trip('Recent past', ['startDate' => $recentPast, 'endDate' => $recentPast]);
		$this->trip('Ongoing', ['startDate' => $ongoingStart, 'endDate' => $ongoingEnd]);
		$this->trip('Undated new');

		$trips = Server::get(TripRepository::class);
		$row = $trips->findOwned($this->userId, $undatedOld) ?? self::fail('trip missing');
		$row->updatedAt = new \DateTimeImmutable('2000-01-01');
		$trips->update($row);

		$this->assertSame(
			['Ongoing', 'Soon upcoming', 'Later upcoming', 'Recent past', 'Older past', 'Undated new', 'Undated old'],
			$this->titles(),
		);
	}

	public function testOnlyLiveTripsOfTheUserAppear(): void {
		$this->trip('Mine');
		$deleted = $this->trip('Deleted');
		$this->writer->apply($this->userId, new Mutation('trip', $deleted, 'delete', null, []));
		$this->trip('Someone elses', [], $this->otherUserId);

		$this->assertSame(['Mine'], $this->titles());
		$this->assertSame(['Someone elses'], $this->titles($this->otherUserId));
	}

	public function testLimitCutsTheList(): void {
		foreach (['A', 'B', 'C'] as $name) {
			$this->trip($name);
		}

		$this->assertCount(2, $this->titles(limit: 2));
		$this->assertSame([], $this->titles(limit: 0));
	}

	public function testItemShowsCoverPreviewSubtitleAndLink(): void {
		$documented = $this->trip('Kyoto', ['startDate' => '2026-04-01', 'endDate' => '2026-04-05']);
		$this->stop($documented, 'Fushimi Inari');
		$photoId = TripPhotoRows::insert($this->userId, $documented, 101, '2026-04-01T10:00:00', 34.967, 135.772);
		$hiddenPhotoId = TripPhotoRows::insert($this->userId, $documented, 102, '2026-04-02T10:00:00', 35.0, 135.7);
		$seen = Server::get(VersionClock::class)->current($this->userId);
		$hideResult = $this->writer->apply($this->userId, new Mutation('tripPhoto', $hiddenPhotoId, 'upsert', $seen, ['hidden' => true]));
		$this->assertSame('applied', $hideResult->status);

		$bare = $this->trip('Summer ideas');

		$items = $this->widget->getItemsV2($this->userId)->getItems();
		$byTitle = [];
		foreach ($items as $item) {
			$byTitle[$item->getTitle()] = $item;
		}

		$this->assertSame('Apr 1 – Apr 5, 2026 · 1 stop · 1 photo', $byTitle['Kyoto']->getSubtitle());
		$this->assertStringEndsWith('/apps/tripbook/trip/' . $documented, $byTitle['Kyoto']->getLink());
		$this->assertStringContainsString('/trip-photos/' . $photoId . '/preview', $byTitle['Kyoto']->getIconUrl());
		$this->assertStringContainsString('crop=1', $byTitle['Kyoto']->getIconUrl());

		$this->assertSame('Planned', $byTitle['Summer ideas']->getSubtitle());
		$this->assertStringEndsWith('/apps/tripbook/trip/' . $bare, $byTitle['Summer ideas']->getLink());
		$this->assertStringEndsWith('app-dark.svg', $byTitle['Summer ideas']->getIconUrl());
	}

	public function testEmptyStateMetadataAndButtons(): void {
		$items = $this->widget->getItemsV2($this->userId);

		$this->assertSame([], $items->getItems());
		$this->assertSame('No trips yet', $items->getEmptyContentMessage());
		$this->assertSame(TripsWidget::WIDGET_ID, $this->widget->getId());
		$this->assertSame('Trips', $this->widget->getTitle());
		$this->assertStringEndsWith('/apps/tripbook/trips', (string)$this->widget->getUrl());

		$buttons = $this->widget->getWidgetButtons($this->userId);
		$this->assertCount(1, $buttons);
		$this->assertSame(WidgetButton::TYPE_MORE, $buttons[0]->getType());
		$this->assertSame('All trips', $buttons[0]->getText());
		$this->assertStringEndsWith('/apps/tripbook/trips', $buttons[0]->getLink());
	}
}
