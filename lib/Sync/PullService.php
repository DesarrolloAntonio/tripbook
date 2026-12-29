<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Sync;

use OCA\Tripbook\Db\CategoryRepository;
use OCA\Tripbook\Db\ChecklistItemRepository;
use OCA\Tripbook\Db\ChecklistTemplateRepository;
use OCA\Tripbook\Db\CollectionRepository;
use OCA\Tripbook\Db\MembershipRepository;
use OCA\Tripbook\Db\PhotoRepository;
use OCA\Tripbook\Db\PlaceRepository;
use OCA\Tripbook\Db\StopRepository;
use OCA\Tripbook\Db\Travel;
use OCA\Tripbook\Db\TravelRepository;
use OCA\Tripbook\Db\TripBookingRepository;
use OCA\Tripbook\Db\TripExpenseRepository;
use OCA\Tripbook\Db\TripPhotoRepository;
use OCA\Tripbook\Db\TripRepository;
use OCA\Tripbook\Db\UserStateRepository;
use OCA\Tripbook\ResponseDefinitions;
use OCA\Tripbook\Service\BookingAttachments;
use OCA\Tripbook\Service\PhotoFiles;
use OCA\Tripbook\Service\SettingsService;
use OCP\IDBConnection;

/**
 * Download half of the sync protocol: every change of the user with version > cursor, in
 * pages that never split a version.
 *
 * Consistency: the user's current version H is read first and every query is bounded by
 * version <= H. Writers allocate versions under the user-row lock (VersionClock) and commit
 * before the next version is handed out, so every row with version <= H is committed and
 * visible once H is, even under READ COMMITTED. Pages are planned on (version, id) keys and
 * only the page is hydrated; a row whose version changed between the two reads (updated
 * concurrently, now > H) is left out of the page and comes in a later pull.
 *
 * @psalm-type Row = array<string, mixed>
 * @psalm-type TravelRow = array{placeId: string, durationS: ?int, distanceM: ?int, status: string, version: int}
 * @psalm-import-type TripbookSyncSettings from ResponseDefinitions
 * @psalm-type PullPage = array{
 *     cursor: int,
 *     hasMore: bool,
 *     reset: bool,
 *     purgedVersion: int,
 *     changes: array{places: list<Row>, collections: list<Row>, memberships: list<Row>, photos: list<Row>, categories: list<Row>, trips: list<Row>, stops: list<Row>, tripPhotos: list<Row>, checklistItems: list<Row>, checklistTemplates: list<Row>, bookings: list<Row>, expenses: list<Row>, travel: list<TravelRow>, settings: TripbookSyncSettings|null},
 *     deleted: array{places: list<string>, collections: list<string>, memberships: list<string>, photos: list<string>, categories: list<string>, trips: list<string>, stops: list<string>, tripPhotos: list<string>, checklistItems: list<string>, checklistTemplates: list<string>, bookings: list<string>, expenses: list<string>}
 * }
 */
final class PullService {
	public const int DEFAULT_LIMIT = 500;
	public const int MAX_LIMIT = 1000;

	private const string TRAVEL = 'travel';

	/** Same-version extension and IN lists never exceed this (Oracle IN-list limit). */
	private const int BATCH = 1000;

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly IDBConnection $connection,
		private readonly UserStateRepository $states,
		private readonly PlaceRepository $places,
		private readonly CollectionRepository $collections,
		private readonly MembershipRepository $memberships,
		private readonly PhotoRepository $photos,
		private readonly TravelRepository $travel,
		private readonly PhotoFiles $photoFiles,
		private readonly CategoryRepository $categories,
		private readonly TripRepository $trips,
		private readonly StopRepository $stops,
		private readonly TripPhotoRepository $tripPhotos,
		private readonly ChecklistItemRepository $checklistItems,
		private readonly ChecklistTemplateRepository $checklistTemplates,
		private readonly TripBookingRepository $bookings,
		private readonly TripExpenseRepository $expenses,
		private readonly BookingAttachments $bookingAttachments,
	) {
	}

	/**
	 * @param int $limit rows per page before the last version is completed, clamped to 1..MAX_LIMIT
	 * @param int|null $purgedVersion the one of the page that gave $cursor; null when the client does not send it
	 * @return PullPage
	 */
	public function pull(string $userId, int $cursor, int $limit = self::DEFAULT_LIMIT, ?int $purgedVersion = null): array {
		$limit = max(1, min(self::MAX_LIMIT, $limit));

		// Read-only transaction: one snapshot on REPEATABLE READ databases; on READ COMMITTED
		// the version bound (see class doc) gives the same guarantee. Nothing is written, so commit and
		// rollback are equivalent; commit on success, rollback on failure.
		$this->connection->beginTransaction();
		try {
			$page = $this->read($userId, $cursor, $limit, $purgedVersion);
			$this->connection->commit();
		} catch (\Throwable $e) {
			$this->connection->rollBack();
			throw $e;
		}

		// After the transaction (file lookups may set up the user's mounts, which writes):
		// a photo whose file was deleted in Files is reported without fileId.
		$page['changes']['photos'] = array_map(function (array $photo) use ($userId): array {
			/** @var mixed $fileId */
			$fileId = $photo['fileId'] ?? null;
			if (is_int($fileId) && $this->photoFiles->find($userId, $fileId) === null) {
				$photo['fileId'] = null;
			}
			return $photo;
		}, $page['changes']['photos']);
		$page['changes']['bookings'] = array_map(
			fn (array $booking): array => $this->bookingAttachments->hydrateRow($userId, $booking),
			$page['changes']['bookings'],
		);
		$page['changes']['expenses'] = array_map(
			fn (array $expense): array => $this->bookingAttachments->hydrateRow($userId, $expense),
			$page['changes']['expenses'],
		);
		return $page;
	}

	/** @return PullPage */
	private function read(string $userId, int $cursor, int $limit, ?int $knownPurge): array {
		$state = $this->states->find($userId);
		$current = $state?->version ?? 0;
		$purged = $state?->purgedVersion ?? 0;
		if ($this->mustReset($cursor, $current, $purged, $knownPurge)) {
			return self::page(0, false, true, $purged);
		}

		// 1. Plan the page on keys: `limit` keys per source are enough to know the first
		//    `limit` keys of the union.
		/** @var array<string, list<array{version: int, id: string}>> $keys */
		$keys = [];
		$versions = [];
		foreach ($this->sources() as $name => $repository) {
			$keys[$name] = $repository->findChangedKeys($userId, $cursor, null, $current, $limit);
			foreach ($keys[$name] as $key) {
				$versions[] = $key['version'];
			}
		}
		$settingsVersion = $state?->settingsVersion ?? 0;
		$withSettings = $settingsVersion > $cursor && $settingsVersion <= $current;
		if ($withSettings) {
			$versions[] = $settingsVersion;
		}
		if ($versions === []) {
			return self::page($cursor, false, false, $purged);
		}
		sort($versions);
		$top = $versions[min($limit, count($versions)) - 1];

		// 2. Never split a version: a source cut by the limit exactly at $top may have more
		//    rows with that version; fetch all of them in batches.
		$hasMore = $withSettings && $settingsVersion > $top;
		/** @var array<string, list<array{version: int, id: string}>> $pageKeys */
		$pageKeys = [];
		foreach ($this->sources() as $name => $repository) {
			$fetched = $keys[$name] ?? [];
			$truncated = count($fetched) >= $limit;
			$last = $fetched === [] ? null : $fetched[array_key_last($fetched)];
			if ($truncated && $last !== null && $last['version'] === $top) {
				$afterId = $last['id'];
				do {
					$more = $repository->findChangedKeys($userId, $top, $afterId, $top, self::BATCH);
					foreach ($more as $key) {
						$fetched[] = $key;
						$afterId = $key['id'];
					}
				} while (count($more) >= self::BATCH);
			}

			$pageKeys[$name] = [];
			foreach ($fetched as $key) {
				if ($key['version'] <= $top) {
					$pageKeys[$name][] = $key;
				} else {
					$hasMore = true;
				}
			}
			// A source cut by the limit may hold rows above $top that were not fetched.
			if (!$hasMore && $truncated) {
				$hasMore = $repository->findChangedKeys($userId, $top, null, $current, 1) !== [];
			}
		}

		// 3. Hydrate only the page.
		$page = self::page($top, $hasMore, false, $purged);
		foreach ($this->syncSources() as $name => $repository) {
			$sourceKeys = $pageKeys[$name] ?? [];
			$byId = $sourceKeys === [] ? [] : $repository->findOwnedByIds($userId, array_column($sourceKeys, 'id'));
			foreach ($sourceKeys as $key) {
				$row = $byId[$key['id']] ?? null;
				if ($row === null) {
					// Purged between the two reads: caught by the purge re-check below.
					continue;
				}
				if ($row->version !== $key['version']) {
					// Updated concurrently (new version > $current): next pull brings it.
					$page['hasMore'] = true;
					continue;
				}
				if ($row->deleted) {
					$page['deleted'][$name][] = $key['id'];
				} else {
					$page['changes'][$name][] = Serializer::toArray($row);
				}
			}
		}

		$travelKeys = $pageKeys[self::TRAVEL] ?? [];
		$travelByPlace = $travelKeys === [] ? [] : $this->travel->findByPlaceIds($userId, array_column($travelKeys, 'id'));
		foreach ($travelKeys as $key) {
			$travel = $travelByPlace[$key['id']] ?? null;
			if ($travel === null) {
				continue;
			}
			if ($travel->version !== $key['version']) {
				$page['hasMore'] = true;
				continue;
			}
			$page['changes']['travel'][] = self::travelToArray($travel);
		}

		if ($withSettings && $state !== null && $settingsVersion <= $top) {
			$page['changes']['settings'] = SettingsService::toArray($state);
		}

		// 4. A purge that committed while we read may have removed tombstones this client
		//    still needed: re-check with the latest purged version.
		$latestPurge = $this->states->find($userId)?->purgedVersion ?? 0;
		if ($this->mustReset($cursor, $current, $latestPurge, $knownPurge)) {
			return self::page(0, false, true, $latestPurge);
		}

		return $page;
	}

	/**
	 * Whether the client may have missed a deletion that is not remembered any more. Below the purge mark it may, unless
	 * it is still the mark of the page before ($knownPurge): what was purged by then was gone before the client got
	 * anything it could have to delete. Without that, a download from 0 in several pages would never get past the mark.
	 */
	private function mustReset(int $cursor, int $current, int $purged, ?int $knownPurge): bool {
		return $cursor < 0
			|| $cursor > $current
			|| ($cursor > 0 && $cursor < $purged && ($knownPurge === null || $knownPurge < $purged));
	}

	/**
	 * Every source of keys: the sync tables and travel.
	 *
	 * @return array{places: PlaceRepository, collections: CollectionRepository, memberships: MembershipRepository, photos: PhotoRepository, categories: CategoryRepository, trips: TripRepository, stops: StopRepository, tripPhotos: TripPhotoRepository, checklistItems: ChecklistItemRepository, checklistTemplates: ChecklistTemplateRepository, bookings: TripBookingRepository, expenses: TripExpenseRepository, travel: TravelRepository}
	 */
	private function sources(): array {
		return [...$this->syncSources(), self::TRAVEL => $this->travel];
	}

	/**
	 * The tables of the syncable entities, by their name in a page.
	 *
	 * @return array{places: PlaceRepository, collections: CollectionRepository, memberships: MembershipRepository, photos: PhotoRepository, categories: CategoryRepository, trips: TripRepository, stops: StopRepository, tripPhotos: TripPhotoRepository, checklistItems: ChecklistItemRepository, checklistTemplates: ChecklistTemplateRepository, bookings: TripBookingRepository, expenses: TripExpenseRepository}
	 */
	private function syncSources(): array {
		return [
			'places' => $this->places,
			'collections' => $this->collections,
			'memberships' => $this->memberships,
			'photos' => $this->photos,
			'categories' => $this->categories,
			'trips' => $this->trips,
			'stops' => $this->stops,
			'tripPhotos' => $this->tripPhotos,
			'checklistItems' => $this->checklistItems,
			'checklistTemplates' => $this->checklistTemplates,
			'bookings' => $this->bookings,
			'expenses' => $this->expenses,
		];
	}

	/** @return TravelRow */
	private static function travelToArray(Travel $travel): array {
		return [
			'placeId' => $travel->placeId,
			'durationS' => $travel->durationS,
			'distanceM' => $travel->distanceM,
			'status' => $travel->status,
			'version' => $travel->version,
		];
	}

	/** @return PullPage */
	private static function page(int $cursor, bool $hasMore, bool $reset, int $purgedVersion): array {
		return [
			'cursor' => $cursor,
			'hasMore' => $hasMore,
			'reset' => $reset,
			'purgedVersion' => $purgedVersion,
			'changes' => ['places' => [], 'collections' => [], 'memberships' => [], 'photos' => [], 'categories' => [], 'trips' => [], 'stops' => [], 'tripPhotos' => [], 'checklistItems' => [], 'checklistTemplates' => [], 'bookings' => [], 'expenses' => [], 'travel' => [], 'settings' => null],
			'deleted' => ['places' => [], 'collections' => [], 'memberships' => [], 'photos' => [], 'categories' => [], 'trips' => [], 'stops' => [], 'tripPhotos' => [], 'checklistItems' => [], 'checklistTemplates' => [], 'bookings' => [], 'expenses' => []],
		];
	}
}
