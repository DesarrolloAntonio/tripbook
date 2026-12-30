<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\UserMigration;

use OCA\Tripbook\AppInfo\Application;
use OCA\Tripbook\Db\CategoryRepository;
use OCA\Tripbook\Db\ChecklistItemRepository;
use OCA\Tripbook\Db\ChecklistTemplateRepository;
use OCA\Tripbook\Db\CollectionRepository;
use OCA\Tripbook\Db\MembershipRepository;
use OCA\Tripbook\Db\PhotoRepository;
use OCA\Tripbook\Db\PlaceRepository;
use OCA\Tripbook\Db\StopRepository;
use OCA\Tripbook\Db\TripBookingRepository;
use OCA\Tripbook\Db\TripExpenseRepository;
use OCA\Tripbook\Db\TripPhotoRepository;
use OCA\Tripbook\Db\TripRepository;
use OCA\Tripbook\Exception\ValidationFailed;
use OCA\Tripbook\Service\PhotoFacts;
use OCA\Tripbook\Service\SettingsService;
use OCA\Tripbook\Sync\AfterCommit;
use OCA\Tripbook\Sync\ApplyResult;
use OCA\Tripbook\Sync\EntityType;
use OCA\Tripbook\Sync\EntityWriter;
use OCA\Tripbook\Sync\Mutation;
use OCA\Tripbook\Sync\Uuid;
use OCP\IDBConnection;
use OCP\UserMigration\IImportSource;
use OCP\UserMigration\UserMigrationException;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Recreates the data of an export (see UserDataExporter) in an account that has no Tripbook
 * data yet, with the same ids.
 *
 * Everything goes through EntityWriter and SettingsService, so validation, versions and hooks
 * are those of any other write (travel times are queued by the places' own hook). The settings
 * and all the rows are written in one transaction: an import either brings all the data or
 * none. The photos' files are linked later by background jobs (PhotoFileLinker, and
 * TripPhotoFileLinker for the photos of trips, which only exist with their file), because the
 * files migrator imports the Files after this migrator.
 *
 * @psalm-import-type AttachmentRecord from AttachmentFileLinker
 * @psalm-import-type TripPhotoRecord from TripPhotoFileLinker
 */
final class UserDataImporter {
	private const string ID = 'id';

	/** @var array<string, CategoryRepository|CollectionRepository|PlaceRepository|MembershipRepository|PhotoRepository|TripRepository|StopRepository|TripPhotoRepository|ChecklistItemRepository|ChecklistTemplateRepository|TripBookingRepository|TripExpenseRepository> entity type => repository */
	private readonly array $repositories;

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly IDBConnection $connection,
		private readonly AfterCommit $afterCommit,
		private readonly EntityWriter $writer,
		private readonly SettingsService $settings,
		private readonly PhotoFileLinker $photoLinker,
		private readonly TripPhotoFileLinker $tripPhotoLinker,
		private readonly AttachmentFileLinker $attachmentLinker,
		private readonly PlaceRepository $places,
		CollectionRepository $collections,
		MembershipRepository $memberships,
		PhotoRepository $photos,
		CategoryRepository $categories,
		TripRepository $trips,
		StopRepository $stops,
		TripPhotoRepository $tripPhotos,
		ChecklistItemRepository $checklistItems,
		ChecklistTemplateRepository $checklistTemplates,
		TripBookingRepository $bookings,
		TripExpenseRepository $expenses,
	) {
		$this->repositories = [
			EntityType::Category->value => $categories,
			EntityType::Collection->value => $collections,
			EntityType::Place->value => $places,
			EntityType::Membership->value => $memberships,
			EntityType::Photo->value => $photos,
			EntityType::Trip->value => $trips,
			EntityType::Stop->value => $stops,
			EntityType::TripPhoto->value => $tripPhotos,
			EntityType::ChecklistTemplate->value => $checklistTemplates,
			EntityType::ChecklistItem->value => $checklistItems,
			EntityType::Booking->value => $bookings,
			EntityType::Expense->value => $expenses,
		];
	}

	/** @throws UserMigrationException the export is not readable or cannot be imported here; nothing is imported */
	public function import(string $userId, IImportSource $source, OutputInterface $output): void {
		foreach ($this->repositories as $repository) {
			if ($repository->hasAnyRow($userId)) {
				throw new UserMigrationException('The account already has Tripbook data; import into an account without any');
			}
		}

		$records = [];
		foreach (ExportLayout::TYPES as $type) {
			$records[$type->value] = $this->hasFile($source, $type) ? $this->readRecords($source, ExportLayout::entities($type)) : [];
		}
		$this->assertIdsFree($records);
		[$records[EntityType::Photo->value], $paths] = $this->withoutPaths($records[EntityType::Photo->value]);
		[$records[EntityType::Booking->value], $bookingAttachments] = $this->withoutAttachmentPaths(EntityType::Booking->value, $records[EntityType::Booking->value]);
		[$records[EntityType::Expense->value], $expenseAttachments] = $this->withoutAttachmentPaths(EntityType::Expense->value, $records[EntityType::Expense->value]);
		$attachments = [...$bookingAttachments, ...$expenseAttachments];
		$tripPhotos = array_values(array_filter(array_map($this->tripPhotoRecord(...), $records[EntityType::TripPhoto->value])));
		$tripCovers = $this->tripCovers($records[EntityType::Trip->value]);
		$settings = array_intersect_key($this->readObject($source, ExportLayout::SETTINGS), array_flip(ExportLayout::SETTINGS_KEYS));

		$this->write($userId, $settings, $records);
		$this->photoLinker->queue($userId, $paths);
		$this->tripPhotoLinker->queue($userId, $tripPhotos, $tripCovers);
		$this->attachmentLinker->queue($userId, $attachments);

		$output->writeln(sprintf(
			'Imported %d categories, %d collections, %d places, %d memberships, %d photos, %d trips, %d checklist templates, %d checklist items, %d bookings and %d expenses; %d photos, %d trip photos and %d attachment groups will get their files in background jobs once the import is finished.',
			count($records[EntityType::Category->value]),
			count($records[EntityType::Collection->value]),
			count($records[EntityType::Place->value]),
			count($records[EntityType::Membership->value]),
			count($records[EntityType::Photo->value]),
			count($records[EntityType::Trip->value]),
			count($records[EntityType::ChecklistTemplate->value]),
			count($records[EntityType::ChecklistItem->value]),
			count($records[EntityType::Booking->value]),
			count($records[EntityType::Expense->value]),
			count($paths),
			count($tripPhotos),
			count($attachments),
		));
	}

	private function hasFile(IImportSource $source, EntityType $type): bool {
		$version = $source->getMigratorVersion(Application::APP_ID) ?? 0;
		return match ($type) {
			EntityType::Category => $version >= ExportLayout::FIRST_VERSION_WITH_CATEGORIES,
			EntityType::Trip, EntityType::Stop, EntityType::TripPhoto => $version >= ExportLayout::FIRST_VERSION_WITH_TRIPS,
			EntityType::ChecklistTemplate, EntityType::ChecklistItem, EntityType::Booking, EntityType::Expense => $version >= ExportLayout::FIRST_VERSION_WITH_TRIP_DETAILS,
			default => true,
		};
	}

	/**
	 * Row ids are unique on the whole server, so a row of another account (typically the source
	 * of a move on the same server) blocks the import.
	 *
	 * @param array<string, list<array<string, mixed>>> $records
	 * @throws UserMigrationException
	 */
	private function assertIdsFree(array $records): void {
		foreach ($this->repositories as $type => $repository) {
			foreach ($records[$type] as $record) {
				if ($repository->idExists($this->idOf($record))) {
					throw new UserMigrationException('The ' . $type . ' ' . $this->idOf($record) . ' already exists on this server (in another account); remove it from there before importing');
				}
			}
		}
	}

	/**
	 * @return array<string, mixed>
	 * @throws UserMigrationException
	 */
	private function readObject(IImportSource $source, string $path): array {
		$data = $this->decode($source, $path);
		if (array_is_list($data) && $data !== []) {
			throw new UserMigrationException($path . ' must contain a JSON object');
		}
		/** @var array<string, mixed> $data */
		return $data;
	}

	/**
	 * @return list<array<string, mixed>>
	 * @throws UserMigrationException
	 */
	private function readRecords(IImportSource $source, string $path): array {
		$records = [];
		/** @psalm-suppress MixedAssignment */
		foreach ($this->decode($source, $path) as $record) {
			if (!is_array($record) || ($record !== [] && array_is_list($record))) {
				throw new UserMigrationException('Every record of ' . $path . ' must be a JSON object');
			}
			/** @var array<string, mixed> $record */
			$records[] = $record;
		}
		return $records;
	}

	/**
	 * @return array<array-key, mixed>
	 * @throws UserMigrationException
	 */
	private function decode(IImportSource $source, string $path): array {
		try {
			$data = json_decode($source->getFileContents($path), true, 512, JSON_THROW_ON_ERROR);
		} catch (\Throwable $e) {
			throw new UserMigrationException('Could not read ' . $path, 0, $e);
		}
		if (!is_array($data)) {
			throw new UserMigrationException($path . ' must contain a JSON object or list');
		}
		return $data;
	}

	/**
	 * Splits the file paths off the photo records.
	 *
	 * @param list<array<string, mixed>> $photos
	 * @return array{list<array<string, mixed>>, array<string, string>} the photo fields, and the paths by photo id (photos without a file have none)
	 * @throws UserMigrationException
	 */
	private function withoutPaths(array $photos): array {
		$paths = [];
		$fields = [];
		foreach ($photos as $photo) {
			/** @psalm-suppress MixedAssignment */
			$path = $photo[ExportLayout::PHOTO_PATH] ?? null;
			unset($photo[ExportLayout::PHOTO_PATH]);
			if (is_string($path)) {
				$paths[$this->idOf($photo)] = $path;
			}
			$fields[] = $photo;
		}
		return [$fields, $paths];
	}

	/**
	 * Splits attachment paths off booking or expense records so rows are created without source
	 * server file ids and linked once Files are imported.
	 *
	 * @param 'booking'|'expense' $type
	 * @param list<array<string, mixed>> $rows
	 * @return array{list<array<string, mixed>>, list<AttachmentRecord>}
	 * @throws UserMigrationException
	 */
	private function withoutAttachmentPaths(string $type, array $rows): array {
		$clean = [];
		$attachments = [];
		foreach ($rows as $row) {
			$id = $this->idOf($row);
			/** @psalm-suppress MixedAssignment */
			$rawPaths = $row[ExportLayout::ATTACHMENT_PATHS] ?? [];
			unset($row[ExportLayout::ATTACHMENT_PATHS]);
			foreach (ExportLayout::ATTACHMENT_FILE_COLUMNS as $col) {
				unset($row[$col]);
			}
			if (!is_array($rawPaths) || !array_is_list($rawPaths)) {
				throw new UserMigrationException('The ' . $type . ' ' . $id . ' of the export has malformed filePaths');
			}
			$paths = [];
			/** @psalm-suppress MixedAssignment */
			foreach ($rawPaths as $path) {
				if (!is_string($path) || $path === '') {
					throw new UserMigrationException('The ' . $type . ' ' . $id . ' of the export has malformed filePaths');
				}
				if (!in_array($path, $paths, true)) {
					$paths[] = $path;
				}
			}
			if ($paths !== []) {
				$attachments[] = ['type' => $type, 'id' => $id, 'paths' => $paths];
			}
			$clean[] = $row;
		}
		return [$clean, $attachments];
	}

	/**
	 * The settings, then the written types in an order that satisfies their references; a place's
	 * cover photo is set last, once the photo exists.
	 *
	 * @param array<string, mixed> $settings
	 * @param array<string, list<array<string, mixed>>> $records
	 * @throws UserMigrationException nothing is written
	 */
	private function write(string $userId, array $settings, array $records): void {
		$mark = $this->afterCommit->mark();
		$this->connection->beginTransaction();
		try {
			$this->applySettings($userId, $settings);
			foreach (ExportLayout::WRITTEN_TYPES as $type) {
				foreach ($records[$type->value] as $record) {
					$this->create($userId, $type, $record);
				}
			}
			$this->setCovers($userId, $records[EntityType::Place->value]);
			$this->connection->commit();
		} catch (\Throwable $e) {
			if ($this->connection->inTransaction()) {
				$this->connection->rollBack();
			}
			$this->afterCommit->discardSince($mark);
			throw $e;
		}
		if (!$this->connection->inTransaction()) {
			$this->afterCommit->run();
		}
	}

	/** @param array<string, mixed> $settings */
	private function applySettings(string $userId, array $settings): void {
		try {
			$this->settings->update($userId, $settings);
		} catch (ValidationFailed $e) {
			throw new UserMigrationException('Invalid Tripbook settings: ' . json_encode($e->errors), 0, $e);
		}
	}

	/**
	 * @param array<string, mixed> $record
	 * @throws UserMigrationException
	 */
	private function create(string $userId, EntityType $type, array $record): void {
		$id = $this->idOf($record);
		unset($record[self::ID]);
		if ($type === EntityType::Place || $type === EntityType::Trip) {
			// Set once the photo exists: places' below, trips' by TripPhotoFileLinker.
			unset($record[ExportLayout::COVER_PHOTO_ID]);
		}
		$this->apply($userId, new Mutation($type->value, $id, Mutation::UPSERT, null, $record));
	}

	/**
	 * A trip photo record of the export in the shape TripPhotoFileLinker takes; null for a photo
	 * whose file was gone when exported.
	 *
	 * @param array<string, mixed> $record
	 * @return TripPhotoRecord|null
	 * @throws UserMigrationException the record is malformed
	 */
	private function tripPhotoRecord(array $record): ?array {
		$id = $this->idOf($record);
		$tripId = $record['tripId'] ?? null;
		$takenAt = $record['takenAt'] ?? null;
		$latitude = $record['latitude'] ?? null;
		$longitude = $record['longitude'] ?? null;
		$hidden = $record['hidden'] ?? false;
		$stopId = $record['stopId'] ?? null;
		$path = $record[ExportLayout::PHOTO_PATH] ?? null;
		$externalSource = $record['externalSource'] ?? null;
		$externalId = $record['externalId'] ?? null;
		$valid = Uuid::isV7($id)
			&& is_string($tripId)
			&& ($takenAt === null || (is_string($takenAt) && self::isTakenAt($takenAt)))
			&& ($latitude === null || ((is_int($latitude) || is_float($latitude)) && abs($latitude) <= 90))
			&& ($longitude === null || ((is_int($longitude) || is_float($longitude)) && abs($longitude) <= 180))
			&& is_bool($hidden)
			&& ($stopId === null || (is_string($stopId) && Uuid::isV7($stopId)))
			&& ($path === null || is_string($path))
			&& ($externalSource === null || is_string($externalSource))
			&& ($externalId === null || is_string($externalId));
		if (!$valid) {
			throw new UserMigrationException('The trip photo ' . $id . ' of the export is malformed');
		}
		if ($path === null && ($externalSource === null || $externalId === null)) {
			return null;
		}
		return [
			'id' => $id,
			'tripId' => $tripId,
			'takenAt' => $takenAt,
			'latitude' => $latitude === null ? null : (float)$latitude,
			'longitude' => $longitude === null ? null : (float)$longitude,
			'hidden' => $hidden,
			'stopId' => $stopId,
			'path' => $path,
			'externalSource' => $externalSource,
			'externalId' => $externalId,
		];
	}

	private static function isTakenAt(string $value): bool {
		$time = \DateTimeImmutable::createFromFormat('!' . PhotoFacts::TIME_FORMAT, $value);
		return $time !== false && $time->format(PhotoFacts::TIME_FORMAT) === $value;
	}

	/**
	 * @param list<array<string, mixed>> $trips
	 * @return array<string, string> cover photo id by trip id
	 * @throws UserMigrationException
	 */
	private function tripCovers(array $trips): array {
		$covers = [];
		foreach ($trips as $trip) {
			/** @psalm-suppress MixedAssignment */
			$cover = $trip[ExportLayout::COVER_PHOTO_ID] ?? null;
			if (is_string($cover)) {
				$covers[$this->idOf($trip)] = $cover;
			}
		}
		return $covers;
	}

	/**
	 * @param list<array<string, mixed>> $places
	 * @throws UserMigrationException
	 */
	private function setCovers(string $userId, array $places): void {
		foreach ($places as $place) {
			/** @psalm-suppress MixedAssignment */
			$cover = $place[ExportLayout::COVER_PHOTO_ID] ?? null;
			if (!is_string($cover)) {
				continue;
			}
			$placeId = $this->idOf($place);
			$row = $this->places->findOwned($userId, $placeId);
			$this->apply($userId, new Mutation(EntityType::Place->value, $placeId, Mutation::UPSERT, $row?->version, [ExportLayout::COVER_PHOTO_ID => $cover]));
		}
	}

	/** @throws UserMigrationException */
	private function apply(string $userId, Mutation $mutation): void {
		$result = $this->writer->apply($userId, $mutation);
		if ($result->status !== ApplyResult::APPLIED) {
			throw new UserMigrationException(sprintf('Could not import %s %s: %s', $mutation->type, $mutation->id, $this->describe($result)));
		}
	}

	private function describe(ApplyResult $result): string {
		return match ($result->reason) {
			ApplyResult::REASON_NOT_FOUND => 'it refers to something that is not in the export',
			ApplyResult::REASON_VALIDATION => (string)json_encode($result->server['errors'] ?? []),
			default => $result->reason ?? ('conflict on ' . implode(', ', $result->conflictFields)),
		};
	}

	/**
	 * @param array<string, mixed> $record
	 * @throws UserMigrationException
	 */
	private function idOf(array $record): string {
		$id = $record[self::ID] ?? null;
		if (!is_string($id)) {
			throw new UserMigrationException('A record of the export has no id');
		}
		return $id;
	}
}
