<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\UserMigration;

use OCA\Tripbook\Db\CollectionRepository;
use OCA\Tripbook\Db\MembershipRepository;
use OCA\Tripbook\Db\PhotoRepository;
use OCA\Tripbook\Db\PlaceRepository;
use OCA\Tripbook\Exception\ValidationFailed;
use OCA\Tripbook\Service\PhotoFiles;
use OCA\Tripbook\Service\PhotoService;
use OCA\Tripbook\Service\SettingsService;
use OCA\Tripbook\Service\TravelQueue;
use OCA\Tripbook\Sync\AfterCommit;
use OCA\Tripbook\Sync\ApplyResult;
use OCA\Tripbook\Sync\EntityType;
use OCA\Tripbook\Sync\EntityWriter;
use OCA\Tripbook\Sync\Mutation;
use OCP\Files\File;
use OCP\IDBConnection;
use OCP\UserMigration\IImportSource;
use OCP\UserMigration\UserMigrationException;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Recreates the data of an export (see UserDataExporter) in an account that has no Tripbook
 * data yet, with the same ids.
 *
 * Everything goes through EntityWriter and SettingsService, so validation, versions and hooks
 * are those of any other write. The rows are written in one transaction: an import either
 * brings all the data or none. Photo files are looked up by their path in the user's Files
 * (the files migrator imports them) and, when the files migrator has not run yet, taken from
 * the export's copy of the Files; a photo whose file is nowhere is left out. Travel times
 * are recalculated in the background afterwards.
 */
final class UserDataImporter {
	private const string ID = 'id';

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly IDBConnection $connection,
		private readonly AfterCommit $afterCommit,
		private readonly EntityWriter $writer,
		private readonly SettingsService $settings,
		private readonly PhotoFiles $photoFiles,
		private readonly PhotoService $photoService,
		private readonly TravelQueue $travelQueue,
		private readonly PlaceRepository $places,
		private readonly CollectionRepository $collections,
		private readonly MembershipRepository $memberships,
		private readonly PhotoRepository $photos,
	) {
	}

	/** @throws UserMigrationException the export is not readable or the account has data; nothing is imported */
	public function import(string $userId, IImportSource $source, OutputInterface $output): void {
		$this->assertSupported($source);
		$this->assertEmptyAccount($userId);

		$records = [];
		foreach (EntityType::cases() as $type) {
			$records[$type->value] = $this->readRecords($source, ExportLayout::entities($type));
		}
		$settings = $this->readObject($source, ExportLayout::SETTINGS);

		[$photos, $contents, $skipped] = $this->withContent($userId, $source, $records[EntityType::Photo->value], $output);
		$records[EntityType::Photo->value] = $photos;

		$this->applySettings($userId, $settings);
		$this->writeRows($userId, $records);
		$linked = $this->linkContent($userId, $source, $contents, $output);

		// The home may be unchanged (none), so make sure the travel times get calculated.
		$this->travelQueue->enqueueUser($userId);
		$output->writeln(sprintf(
			'Imported %d collections, %d places, %d memberships and %d photos (%d with their file, %d skipped because the file is missing).',
			count($records[EntityType::Collection->value]),
			count($records[EntityType::Place->value]),
			count($records[EntityType::Membership->value]),
			count($photos),
			$linked,
			$skipped,
		));
	}

	/** @throws UserMigrationException */
	private function assertSupported(IImportSource $source): void {
		$meta = $this->readObject($source, ExportLayout::META);
		$version = $meta[ExportLayout::META_SCHEMA_VERSION] ?? null;
		if ($version !== ExportLayout::SCHEMA_VERSION) {
			throw new UserMigrationException('Unsupported Tripbook export version ' . json_encode($version) . ' (this server reads version ' . ExportLayout::SCHEMA_VERSION . ')');
		}
	}

	/** @throws UserMigrationException */
	private function assertEmptyAccount(string $userId): void {
		foreach ([$this->places, $this->collections, $this->memberships, $this->photos] as $repository) {
			if ($repository->hasAnyRow($userId)) {
				throw new UserMigrationException('The account already has Tripbook data; import into an account without any');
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
	 * Finds where each photo's content is and leaves out the photos that have none: the file is
	 * in the user's Files already (e.g. the files migrator ran first), or else the export
	 * carries it (the files migrator has not run yet).
	 *
	 * @param list<array<string, mixed>> $photos
	 * @return array{list<array<string, mixed>>, array<string, File|ExportedPhoto>, int} the photos to create, their content by photo id, the number left out
	 */
	private function withContent(string $userId, IImportSource $source, array $photos, OutputInterface $output): array {
		$kept = [];
		$contents = [];
		$skipped = 0;
		foreach ($photos as $photo) {
			/** @psalm-suppress MixedAssignment */
			$path = $photo[ExportLayout::PHOTO_PATH] ?? null;
			if (is_string($path)) {
				$content = $this->contentAt($userId, $source, $path, $photo['mime'] ?? null);
				if ($content === null) {
					$output->writeln('Skipping photo ' . $this->idOf($photo) . ': its file ' . $path . ' is neither in the account\'s Files nor in the export.');
					$skipped++;
					continue;
				}
				$contents[$this->idOf($photo)] = $content;
			}
			$kept[] = $photo;
		}
		return [$kept, $contents, $skipped];
	}

	private function contentAt(string $userId, IImportSource $source, string $path, mixed $mime): File|ExportedPhoto|null {
		$file = $this->photoFiles->findByPath($userId, $path);
		if ($file !== null) {
			return $file;
		}
		$archivePath = ExportLayout::FILES_MIGRATOR_ROOT . $path;
		if (is_string($mime) && $source->pathExists($archivePath)) {
			return new ExportedPhoto($archivePath, $mime);
		}
		return null;
	}

	/** @param array<string, mixed> $settings */
	private function applySettings(string $userId, array $settings): void {
		try {
			$this->settings->update($userId, array_intersect_key($settings, ['home' => true, 'photoFolder' => true]));
		} catch (ValidationFailed $e) {
			throw new UserMigrationException('Invalid Tripbook settings: ' . json_encode($e->errors), 0, $e);
		}
	}

	/**
	 * Collections, places, memberships and photos, in an order that satisfies their references.
	 * A place's cover photo is set last, once the photo exists.
	 *
	 * @param array<string, list<array<string, mixed>>> $records
	 * @throws UserMigrationException nothing is written
	 */
	private function writeRows(string $userId, array $records): void {
		$mark = $this->afterCommit->mark();
		$this->connection->beginTransaction();
		try {
			foreach ([EntityType::Collection, EntityType::Place, EntityType::Membership, EntityType::Photo] as $type) {
				$withoutCover = $type === EntityType::Place;
				foreach ($records[$type->value] as $record) {
					$this->create($userId, $type, $record, $withoutCover);
				}
			}
			$this->setCovers($userId, $records[EntityType::Place->value], $records[EntityType::Photo->value]);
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

	/**
	 * @param array<string, mixed> $record
	 * @throws UserMigrationException
	 */
	private function create(string $userId, EntityType $type, array $record, bool $withoutCover): void {
		$id = $this->idOf($record);
		unset($record[self::ID], $record[ExportLayout::PHOTO_PATH], $record['mime']);
		if ($withoutCover) {
			unset($record['coverPhotoId']);
		}
		$this->apply($userId, new Mutation($type->value, $id, Mutation::UPSERT, null, $record));
	}

	/**
	 * @param list<array<string, mixed>> $places
	 * @param list<array<string, mixed>> $photos
	 * @throws UserMigrationException
	 */
	private function setCovers(string $userId, array $places, array $photos): void {
		$imported = array_flip(array_map($this->idOf(...), $photos));
		foreach ($places as $place) {
			/** @psalm-suppress MixedAssignment */
			$cover = $place['coverPhotoId'] ?? null;
			if (!is_string($cover) || !isset($imported[$cover])) {
				continue;
			}
			$placeId = $this->idOf($place);
			$row = $this->places->findOwned($userId, $placeId);
			$this->apply($userId, new Mutation(EntityType::Place->value, $placeId, Mutation::UPSERT, $row?->version, ['coverPhotoId' => $cover]));
		}
	}

	/** @throws UserMigrationException */
	private function apply(string $userId, Mutation $mutation): void {
		$result = $this->writer->apply($userId, $mutation);
		if ($result->status !== ApplyResult::APPLIED || $result->version === null) {
			throw new UserMigrationException(sprintf('Could not import %s %s: %s', $mutation->type, $mutation->id, $this->describe($result)));
		}
	}

	private function describe(ApplyResult $result): string {
		return match ($result->reason) {
			// Row ids are unique on the whole server.
			ApplyResult::REASON_NOT_FOUND => 'the id is already used by another account on this server',
			ApplyResult::REASON_VALIDATION => (string)json_encode($result->server['errors'] ?? []),
			default => $result->reason ?? ('conflict on ' . implode(', ', $result->conflictFields)),
		};
	}

	/**
	 * Gives the imported photos their content; content that cannot be used is reported and the
	 * photo stays without it.
	 *
	 * @param array<string, File|ExportedPhoto> $contents by photo id
	 * @return int how many photos got their content
	 */
	private function linkContent(string $userId, IImportSource $source, array $contents, OutputInterface $output): int {
		$linked = 0;
		foreach ($contents as $photoId => $content) {
			try {
				if ($content instanceof File) {
					$this->photoService->attachFile($userId, $photoId, $content);
				} else {
					$this->photoService->storeContent($userId, $photoId, $content->mime, $source->getFileAsStream($content->path));
				}
				$linked++;
			} catch (\InvalidArgumentException $e) {
				$output->writeln('Photo ' . $photoId . ' has no content: ' . $e->getMessage());
			}
		}
		return $linked;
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
