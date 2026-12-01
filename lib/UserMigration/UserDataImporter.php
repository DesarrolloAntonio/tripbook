<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\UserMigration;

use OCA\Tripbook\AppInfo\Application;
use OCA\Tripbook\Db\CategoryRepository;
use OCA\Tripbook\Db\CollectionRepository;
use OCA\Tripbook\Db\MembershipRepository;
use OCA\Tripbook\Db\PhotoRepository;
use OCA\Tripbook\Db\PlaceRepository;
use OCA\Tripbook\Exception\ValidationFailed;
use OCA\Tripbook\Service\SettingsService;
use OCA\Tripbook\Sync\AfterCommit;
use OCA\Tripbook\Sync\ApplyResult;
use OCA\Tripbook\Sync\EntityType;
use OCA\Tripbook\Sync\EntityWriter;
use OCA\Tripbook\Sync\Mutation;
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
 * none. The photos' files are linked later by a background job (PhotoFileLinker), because the
 * files migrator imports the Files after this migrator.
 */
final class UserDataImporter {
	private const string ID = 'id';

	/** @var array<string, CategoryRepository|CollectionRepository|PlaceRepository|MembershipRepository|PhotoRepository> entity type => repository */
	private readonly array $repositories;

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly IDBConnection $connection,
		private readonly AfterCommit $afterCommit,
		private readonly EntityWriter $writer,
		private readonly SettingsService $settings,
		private readonly PhotoFileLinker $photoLinker,
		private readonly PlaceRepository $places,
		CollectionRepository $collections,
		MembershipRepository $memberships,
		PhotoRepository $photos,
		CategoryRepository $categories,
	) {
		$this->repositories = [
			EntityType::Category->value => $categories,
			EntityType::Collection->value => $collections,
			EntityType::Place->value => $places,
			EntityType::Membership->value => $memberships,
			EntityType::Photo->value => $photos,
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
		foreach (EntityType::cases() as $type) {
			$records[$type->value] = $this->hasFile($source, $type) ? $this->readRecords($source, ExportLayout::entities($type)) : [];
		}
		$this->assertIdsFree($records);
		[$records[EntityType::Photo->value], $paths] = $this->withoutPaths($records[EntityType::Photo->value]);
		$settings = array_intersect_key($this->readObject($source, ExportLayout::SETTINGS), array_flip(ExportLayout::SETTINGS_KEYS));

		$this->write($userId, $settings, $records);
		$this->photoLinker->queue($userId, $paths);

		$output->writeln(sprintf(
			'Imported %d categories, %d collections, %d places, %d memberships and %d photos; %d photos will get their files in a background job once the import is finished.',
			count($records[EntityType::Category->value]),
			count($records[EntityType::Collection->value]),
			count($records[EntityType::Place->value]),
			count($records[EntityType::Membership->value]),
			count($records[EntityType::Photo->value]),
			count($paths),
		));
	}

	private function hasFile(IImportSource $source, EntityType $type): bool {
		return $type !== EntityType::Category
			|| ($source->getMigratorVersion(Application::APP_ID) ?? 0) >= ExportLayout::FIRST_VERSION_WITH_CATEGORIES;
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
	 * The settings, then categories, collections, places, memberships and photos in an order that satisfies
	 * their references; a place's cover photo is set last, once the photo exists.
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
			foreach ([EntityType::Category, EntityType::Collection, EntityType::Place, EntityType::Membership, EntityType::Photo] as $type) {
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
		if ($type === EntityType::Place) {
			unset($record[ExportLayout::COVER_PHOTO_ID]);
		}
		$this->apply($userId, new Mutation($type->value, $id, Mutation::UPSERT, null, $record));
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
