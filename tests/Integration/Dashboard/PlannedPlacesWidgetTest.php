<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Integration\Dashboard;

use OCA\Tripbook\Dashboard\PlannedPlacesWidget;
use OCA\Tripbook\Db\PhotoRepository;
use OCA\Tripbook\Db\PlaceRepository;
use OCA\Tripbook\Db\Travel;
use OCA\Tripbook\Db\TravelRepository;
use OCA\Tripbook\Service\SettingsService;
use OCA\Tripbook\Sync\AfterCommit;
use OCA\Tripbook\Sync\EntityWriter;
use OCA\Tripbook\Sync\Mutation;
use OCA\Tripbook\Sync\VersionClock;
use OCP\Dashboard\Model\WidgetButton;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\Server;
use PHPUnit\Framework\TestCase;

final class PlannedPlacesWidgetTest extends TestCase {
	private const array TABLES = ['tripbook_memberships', 'tripbook_collections', 'tripbook_photos', 'tripbook_places', 'tripbook_travel', 'tripbook_users'];
	private const array HOME = ['lat' => 40.0, 'lon' => -3.0, 'label' => null];
	private const int ONE_HOUR = 3600;
	private const int ONE_HOUR_TWENTY = 4800;

	private IDBConnection $connection;
	private EntityWriter $writer;
	private PlannedPlacesWidget $widget;
	private string $userId;
	private string $otherUserId;

	protected function setUp(): void {
		$this->connection = Server::get(IDBConnection::class);
		$this->writer = Server::get(EntityWriter::class);
		$this->widget = Server::get(PlannedPlacesWidget::class);
		$suffix = bin2hex(random_bytes(6));
		$this->userId = 'widget-' . $suffix;
		$this->otherUserId = 'widget-other-' . $suffix;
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

	private function uuid(): string {
		$hex = bin2hex(random_bytes(16));
		$hex[12] = '7';
		$hex[16] = dechex(8 | (hexdec($hex[16]) & 3));
		return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' . substr($hex, 12, 4) . '-' . substr($hex, 16, 4) . '-' . substr($hex, 20);
	}

	/** @param array<string, mixed> $fields */
	private function place(string $name, array $fields = [], ?string $userId = null, ?int $driveSeconds = null): string {
		$id = $this->uuid();
		$owner = $userId ?? $this->userId;
		$result = $this->writer->apply($owner, new Mutation('place', $id, 'upsert', null, ['name' => $name, ...$fields]));
		$this->assertSame('applied', $result->status, json_encode($result->server) ?: '');
		if ($driveSeconds !== null) {
			$travel = new Travel();
			$travel->placeId = $id;
			$travel->userId = $owner;
			$travel->durationS = $driveSeconds;
			$travel->distanceM = $driveSeconds * 10;
			$travel->status = Travel::OK;
			Server::get(TravelRepository::class)->insert($travel);
		}
		return $id;
	}

	private function setHome(): void {
		Server::get(SettingsService::class)->update($this->userId, ['home' => self::HOME]);
	}

	/** @return list<string> */
	private function titles(?string $userId = null, int $limit = 10): array {
		return array_map(static fn ($item) => $item->getTitle(), $this->widget->getItemsV2($userId ?? $this->userId, null, $limit)->getItems());
	}

	public function testNearestFirstWhenHomeIsSetAndPlacesWithoutATimeFollow(): void {
		$this->setHome();
		$this->place('Far', driveSeconds: self::ONE_HOUR_TWENTY);
		$this->place('Unknown');
		$this->place('Near', driveSeconds: self::ONE_HOUR);

		$this->assertSame(['Near', 'Far', 'Unknown'], $this->titles());
	}

	public function testMostRecentlyChangedFirstWithoutHome(): void {
		$old = $this->place('Old');
		$this->place('New');
		$places = Server::get(PlaceRepository::class);
		$place = $places->findOwned($this->userId, $old) ?? self::fail('place missing');
		$place->updatedAt = new \DateTimeImmutable('2000-01-01');
		$places->update($place);

		$this->assertSame(['New', 'Old'], $this->titles());
	}

	public function testOnlyLivePlannedPlacesOfTheUserAppear(): void {
		$this->place('Planned');
		$this->place('Visited', ['status' => 'visited']);
		$deleted = $this->place('Deleted');
		$this->writer->apply($this->userId, new Mutation('place', $deleted, 'delete', null, []));
		$this->place('Someone elses', [], $this->otherUserId);

		$this->assertSame(['Planned'], $this->titles());
		$this->assertSame(['Someone elses'], $this->titles($this->otherUserId));
	}

	public function testLimitCutsTheList(): void {
		foreach (['A', 'B', 'C'] as $name) {
			$this->place($name);
		}

		$this->assertCount(2, $this->titles(limit: 2));
		$this->assertSame([], $this->titles(limit: 0));
	}

	public function testItemShowsDriveTimeOrLocation(): void {
		$this->setHome();
		$withTime = $this->place('Timed', ['locationText' => 'Segovia'], driveSeconds: self::ONE_HOUR_TWENTY);
		$this->place('Located', ['locationText' => 'Ávila']);
		$this->place('Bare');

		$items = $this->widget->getItemsV2($this->userId)->getItems();

		// Places without a drive time come in no particular order.
		$subtitles = array_column(array_map(static fn ($item) => [$item->getTitle(), $item->getSubtitle()], $items), 1, 0);
		$this->assertEquals(['Timed' => '1 h 20 min', 'Located' => 'Ávila', 'Bare' => ''], $subtitles);
		$this->assertSame('Timed', $items[0]->getTitle());
		$this->assertStringEndsWith('/apps/tripbook/place/' . $withTime, $items[0]->getLink());
		$this->assertStringEndsWith('app-dark.svg', $items[0]->getIconUrl(), 'no cover: the app icon');
	}

	public function testItemIconIsTheCoverPreview(): void {
		$placeId = $this->place('Con foto');
		$photoId = $this->uuid();
		$result = $this->writer->apply($this->userId, new Mutation('photo', $photoId, 'upsert', null, ['placeId' => $placeId]));
		$this->assertSame('applied', $result->status);
		$seen = Server::get(VersionClock::class)->current($this->userId);
		$this->writer->apply($this->userId, new Mutation('place', $placeId, 'upsert', $seen, ['name' => 'Con foto', 'coverPhotoId' => $photoId]));
		$photos = Server::get(PhotoRepository::class);
		$photo = $photos->findOwned($this->userId, $photoId) ?? self::fail('photo missing');
		$photo->fileId = 1;
		$photos->update($photo);

		$item = $this->widget->getItemsV2($this->userId)->getItems()[0];

		$this->assertStringContainsString('/photos/' . $photoId . '/preview', $item->getIconUrl());
	}

	public function testEmptyStateMessage(): void {
		$items = $this->widget->getItemsV2($this->userId);

		$this->assertSame([], $items->getItems());
		$this->assertSame('No places to visit yet', $items->getEmptyContentMessage());
	}

	public function testButtonsOpenTheAppAndTheNewPlaceForm(): void {
		$buttons = $this->widget->getWidgetButtons($this->userId);

		$this->assertSame([WidgetButton::TYPE_NEW, WidgetButton::TYPE_MORE], array_map(static fn (WidgetButton $b) => $b->getType(), $buttons));
		$this->assertSame(['New place', 'Open Tripbook'], array_map(static fn (WidgetButton $b) => $b->getText(), $buttons));
		$this->assertStringEndsWith('/apps/tripbook/place/new', $buttons[0]->getLink());
		$this->assertStringEndsWith('/apps/tripbook/', $buttons[1]->getLink());
		$this->assertSame('Places to visit', $this->widget->getTitle());
	}
}
