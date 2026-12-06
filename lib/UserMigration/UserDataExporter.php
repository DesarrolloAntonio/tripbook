<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\UserMigration;

use OCA\Tripbook\Db\CategoryRepository;
use OCA\Tripbook\Db\CollectionRepository;
use OCA\Tripbook\Db\MembershipRepository;
use OCA\Tripbook\Db\Photo;
use OCA\Tripbook\Db\PhotoRepository;
use OCA\Tripbook\Db\PlaceRepository;
use OCA\Tripbook\Db\StopRepository;
use OCA\Tripbook\Db\TripPhoto;
use OCA\Tripbook\Db\TripPhotoRepository;
use OCA\Tripbook\Db\TripRepository;
use OCA\Tripbook\Service\PhotoFiles;
use OCA\Tripbook\Service\SettingsService;
use OCA\Tripbook\Sync\EntityType;
use OCA\Tripbook\Sync\Serializer;
use OCP\UserMigration\IExportDestination;
use OCP\UserMigration\UserMigrationException;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Writes a user's categories, collections, places, memberships, photo records, trips, stops, trip
 * photo records and settings (JSON files, see ExportLayout) into a user export. Not exported: travel times (recalculated on import),
 * tombstones, autofill requests and sync clients. Photo files are not exported either: the
 * files migrator exports them with the user's Files, and each photo and trip photo record
 * names its file by its path there.
 */
final class UserDataExporter {
	/** What one record takes in the export, for the size estimate (KiB). */
	private const int KIB_PER_RECORD = 2;

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly PlaceRepository $places,
		private readonly CollectionRepository $collections,
		private readonly MembershipRepository $memberships,
		private readonly PhotoRepository $photos,
		private readonly PhotoFiles $photoFiles,
		private readonly SettingsService $settings,
		private readonly CategoryRepository $categories,
		private readonly TripRepository $trips,
		private readonly StopRepository $stops,
		private readonly TripPhotoRepository $tripPhotos,
	) {
	}

	public function estimateKib(string $userId): int {
		$records = $this->places->countLive($userId) + $this->collections->countLive($userId)
			+ $this->memberships->countLive($userId) + $this->photos->countLive($userId) + $this->categories->countLive($userId)
			+ $this->trips->countLive($userId) + $this->stops->countLive($userId) + $this->tripPhotos->countLive($userId);
		return $records * self::KIB_PER_RECORD;
	}

	/** @throws UserMigrationException */
	public function export(string $userId, IExportDestination $destination, OutputInterface $output): void {
		$this->write($destination, ExportLayout::SETTINGS, array_intersect_key($this->settings->get($userId), array_flip(ExportLayout::SETTINGS_KEYS)));

		$records = [
			EntityType::Collection->value => $this->records($this->collections->findAllLive($userId)),
			EntityType::Place->value => $this->records($this->places->findAllLive($userId)),
			EntityType::Membership->value => $this->records($this->memberships->findAllLive($userId)),
			EntityType::Photo->value => array_map(fn (Photo $photo): array => $this->photoRecord($userId, $photo), $this->photos->findAllLive($userId)),
			EntityType::Category->value => $this->records($this->categories->findAllLive($userId)),
		];
		$records[EntityType::Trip->value] = array_map(
			static fn (array $trip): array => array_diff_key($trip, array_flip(ExportLayout::TRIP_LOCAL_COLUMNS)),
			$this->records($this->trips->findAllLive($userId)),
		);
		$records[EntityType::Stop->value] = $this->records($this->stops->findAllLive($userId));
		$records[EntityType::TripPhoto->value] = array_map(fn (TripPhoto $photo): array => $this->tripPhotoRecord($userId, $photo), $this->tripPhotos->findAllLive($userId));
		foreach (ExportLayout::TYPES as $type) {
			$this->write($destination, ExportLayout::entities($type), $records[$type->value]);
			$output->writeln('Exported ' . count($records[$type->value]) . ' ' . $type->value . ' records.');
		}
	}

	/**
	 * @param list<object> $rows
	 * @return list<array<string, mixed>>
	 */
	private function records(array $rows): array {
		return array_map(static fn (object $row): array => array_diff_key(Serializer::toArray($row), array_flip(ExportLayout::BOOKKEEPING)), $rows);
	}

	/**
	 * The photo's data, with the path of its file instead of the file id and type of the source server
	 * (null when the photo has no file, or it was deleted in Files).
	 *
	 * @return array<string, mixed>
	 */
	private function photoRecord(string $userId, Photo $photo): array {
		$record = array_diff_key($this->records([$photo])[0], array_flip(ExportLayout::PHOTO_FILE_COLUMNS));
		$record[ExportLayout::PHOTO_PATH] = $this->photoFiles->relativePath($userId, $photo->fileId);
		return $record;
	}

	/**
	 * The trip photo's data, with the path of its file instead of the file id (null when the file
	 * is gone from Files).
	 *
	 * @return array<string, mixed>
	 */
	private function tripPhotoRecord(string $userId, TripPhoto $photo): array {
		$record = array_diff_key($this->records([$photo])[0], array_flip(ExportLayout::TRIP_PHOTO_FILE_COLUMNS));
		$record[ExportLayout::PHOTO_PATH] = $this->photoFiles->relativePath($userId, $photo->fileId);
		return $record;
	}

	/**
	 * @param array<array-key, mixed> $data
	 * @throws UserMigrationException
	 */
	private function write(IExportDestination $destination, string $path, array $data): void {
		try {
			$destination->addFileContents($path, json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
		} catch (\JsonException $e) {
			throw new UserMigrationException('Could not encode ' . $path, 0, $e);
		}
	}
}
