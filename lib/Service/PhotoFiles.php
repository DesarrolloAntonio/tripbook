<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

use OCA\Tripbook\Db\Photo;
use OCA\Tripbook\Db\UserStateRepository;
use OCA\Tripbook\Exception\FileLocked;
use OCA\Tripbook\Exception\QuotaExceeded;
use OCA\Tripbook\Sync\AfterCommit;
use OCA\Tripbook\Sync\Serializer;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\NotEnoughSpaceException;
use OCP\Files\NotFoundException;
use OCP\Files\NotPermittedException;
use OCP\Lock\LockedException;
use Psr\Log\LoggerInterface;

/**
 * Photo files in the user's Files: `<photo_folder>/<placeId>/<photoId>.<ext>`.
 *
 * Never call these methods inside a database transaction (filesystem work must not hold
 * DB locks); cascades use trashAfterCommit().
 */
final class PhotoFiles {
	/** Accepted upload types => file extension. */
	public const array EXTENSIONS = [
		'image/jpeg' => 'jpg',
		'image/png' => 'png',
		'image/webp' => 'webp',
		'image/heic' => 'heic',
	];

	/** Enough of a file to tell its type. */
	private const int SNIFF_BYTES = 4096;

	/**
	 * The type of an image by its bytes: what a client or another server says it is, is not
	 * trusted.
	 *
	 * @param resource $content rewound again afterwards
	 * @return ?string a key of EXTENSIONS; null when it is no image of an accepted type
	 */
	public static function typeOf($content): ?string {
		$head = fread($content, self::SNIFF_BYTES);
		rewind($content);
		$mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($head === false ? '' : $head);
		return is_string($mime) && isset(self::EXTENSIONS[$mime]) ? $mime : null;
	}

	/**
	 * Marker that keeps the photo folder out of the Photos and Memories timelines. Both look
	 * for it by name; Photos also requires it to be empty (size 0).
	 */
	public const string NOMEDIA = '.nomedia';

	/** @var array<string, Folder> user id => user folder, cached for the request */
	private array $userFolders = [];

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly IRootFolder $rootFolder,
		private readonly UserStateRepository $states,
		private readonly AfterCommit $afterCommit,
		private readonly LoggerInterface $logger,
	) {
	}

	/**
	 * Writes the content of a photo, replacing the file if it exists (same file id).
	 *
	 * @param resource $stream
	 * @return array{File, bool} the file and whether it was created by this call
	 * @throws \InvalidArgumentException unsupported mime type
	 * @throws QuotaExceeded the user's storage is full
	 * @throws FileLocked
	 * @throws NotPermittedException|\OCP\Files\GenericFileException
	 */
	public function store(string $userId, string $placeId, string $photoId, string $mime, $stream): array {
		try {
			return $this->write($userId, $placeId, $photoId, $mime, $stream);
		} catch (NotEnoughSpaceException $e) {
			throw new QuotaExceeded('No room for photo ' . $photoId, 0, $e);
		} catch (LockedException $e) {
			throw new FileLocked('Photo ' . $photoId . ' is locked', 0, $e);
		}
	}

	/**
	 * @param resource $stream
	 * @return array{File, bool}
	 * @throws \InvalidArgumentException|NotPermittedException|\OCP\Files\GenericFileException|NotEnoughSpaceException|LockedException
	 */
	private function write(string $userId, string $placeId, string $photoId, string $mime, $stream): array {
		$extension = self::EXTENSIONS[$mime] ?? throw new \InvalidArgumentException('Unsupported photo type ' . $mime);
		$folder = self::ensureFolder($this->photoFolder($userId), $placeId);
		$name = $photoId . '.' . $extension;
		$existing = $folder->nodeExists($name) ? $folder->get($name) : null;
		if ($existing !== null && !$existing instanceof File) {
			throw new NotPermittedException('A folder is in the way of photo file ' . $name);
		}
		self::assertFits($folder, BoundedStream::size($stream) - ($existing?->getSize() ?? 0));
		if ($existing !== null) {
			$file = $existing;
			$file->putContent($stream);
			return [$file, false];
		}
		return [$folder->newFile($name, $stream), true];
	}

	/**
	 * Stores a booking attachment under `<photo_folder>/bookings/<bookingId>/` idempotently.
	 *
	 * Repeating the same upload (same sanitized name and SHA-256 content) returns the existing
	 * file without creating a duplicate. If a different file already occupies the name, a
	 * deterministic short hash suffix is appended so retries of that file remain idempotent too.
	 *
	 * @param resource $stream rewound stream of the attachment bytes
	 * @throws QuotaExceeded the user's storage is full
	 * @throws FileLocked
	 * @throws NotPermittedException|\OCP\Files\GenericFileException
	 */
	public function storeBookingAttachment(string $userId, string $bookingId, string $fileName, $stream, string $sha256): File {
		return $this->storeAttachmentIn($userId, 'bookings/' . $bookingId, $fileName, $stream, $sha256);
	}

	/**
	 * Stores an expense receipt attachment under `<photo_folder>/expenses/<expenseId>/` idempotently.
	 *
	 * @param resource $stream rewound stream of the attachment bytes
	 * @throws QuotaExceeded the user's storage is full
	 * @throws FileLocked
	 * @throws NotPermittedException|\OCP\Files\GenericFileException
	 */
	public function storeExpenseAttachment(string $userId, string $expenseId, string $fileName, $stream, string $sha256): File {
		return $this->storeAttachmentIn($userId, 'expenses/' . $expenseId, $fileName, $stream, $sha256);
	}

	/**
	 * Stores a trip photo uploaded directly from a client under `<photo_folder>/trips/<tripId>/` idempotently.
	 *
	 * @param resource $stream rewound stream of the image bytes
	 * @throws QuotaExceeded the user's storage is full
	 * @throws FileLocked
	 * @throws NotPermittedException|\OCP\Files\GenericFileException
	 */
	public function storeTripPhoto(string $userId, string $tripId, string $fileName, $stream, string $sha256): File {
		return $this->storeAttachmentIn($userId, 'trips/' . $tripId, $fileName, $stream, $sha256);
	}

	/**
	 * Stores a trip photo directly into a user-chosen Nextcloud Files folder idempotently.
	 *
	 * @param resource $stream rewound stream of the image bytes
	 * @throws QuotaExceeded the user's storage is full
	 * @throws FileLocked
	 * @throws NotPermittedException|\OCP\Files\GenericFileException
	 */
	public function storeTripPhotoInFolder(Folder $folder, string $fileName, $stream, string $sha256): File {
		return $this->storeInFolder($folder, $fileName, $stream, $sha256);
	}

	/**
	 * Creates (if missing) and returns a relative folder under the user's home Files.
	 *
	 * @throws QuotaExceeded
	 * @throws NotPermittedException
	 */
	public function ensureUserFolder(string $userId, string $relativePath): Folder {
		return self::ensureFolder($this->userFolder($userId), $relativePath);
	}

	/**
	 * Moves files previously uploaded to `<photo_folder>/trips/<tripId>/` into `$targetFolder`.
	 * Moving within Nextcloud Files preserves each file's `fileId` so TripPhoto references stay valid.
	 */
	public function moveTripUploadsToFolder(string $userId, string $tripId, Folder $targetFolder): int {
		$path = ($this->states->find($userId)?->photoFolder ?? 'Tripbook') . '/trips/' . $tripId;
		$userFolder = $this->userFolder($userId);
		if (!$userFolder->nodeExists($path)) {
			return 0;
		}
		try {
			$sourceFolder = $userFolder->get($path);
		} catch (NotFoundException|NotPermittedException) {
			return 0;
		}
		if (!$sourceFolder instanceof Folder || $sourceFolder->getId() === $targetFolder->getId()) {
			return 0;
		}
		$moved = 0;
		foreach ($sourceFolder->getDirectoryListing() as $node) {
			if (!$node instanceof File || !self::isImage($node)) {
				continue;
			}
			try {
				$targetName = $targetFolder->getNonExistingName($node->getName());
				$targetPath = rtrim($targetFolder->getPath(), '/') . '/' . $targetName;
				$node->move($targetPath);
				$moved++;
			} catch (\Throwable $e) {
				$this->logger->warning('Could not move uploaded trip photo {name} into linked folder: {message}', [
					'app' => 'tripbook',
					'name' => $node->getName(),
					'message' => $e->getMessage(),
				]);
			}
		}
		return $moved;
	}

	/**
	 * @param resource $stream
	 * @throws QuotaExceeded
	 * @throws FileLocked
	 * @throws NotPermittedException|\OCP\Files\GenericFileException
	 */
	private function storeAttachmentIn(string $userId, string $subpath, string $fileName, $stream, string $sha256): File {
		try {
			$folder = self::ensureFolder($this->photoFolder($userId), $subpath);
		} catch (NotEnoughSpaceException $e) {
			throw new QuotaExceeded('No room for file ' . $fileName, 0, $e);
		} catch (LockedException $e) {
			throw new FileLocked('File ' . $fileName . ' is locked', 0, $e);
		}
		return $this->storeInFolder($folder, $fileName, $stream, $sha256);
	}

	/**
	 * @param resource $stream
	 * @throws QuotaExceeded
	 * @throws FileLocked
	 * @throws NotPermittedException|\OCP\Files\GenericFileException
	 */
	private function storeInFolder(Folder $folder, string $fileName, $stream, string $sha256): File {
		try {
			$safeName = self::sanitizeAttachmentName($fileName);
			$size = BoundedStream::size($stream);

			if ($folder->nodeExists($safeName)) {
				$existing = $folder->get($safeName);
				if ($existing instanceof File && self::fileMatchesHash($existing, $size, $sha256)) {
					return $existing;
				}
				$safeName = self::withHashSuffix($safeName, substr($sha256, 0, 8));
				if ($folder->nodeExists($safeName)) {
					$dedup = $folder->get($safeName);
					if ($dedup instanceof File && self::fileMatchesHash($dedup, $size, $sha256)) {
						return $dedup;
					}
					if (!$dedup instanceof File) {
						throw new NotPermittedException('A folder is in the way of attachment ' . $safeName);
					}
					self::assertFits($folder, $size - $dedup->getSize());
					$dedup->putContent($stream);
					return $dedup;
				}
			}

			self::assertFits($folder, $size);
			return $folder->newFile($safeName, $stream);
		} catch (NotEnoughSpaceException $e) {
			throw new QuotaExceeded('No room for file ' . $fileName, 0, $e);
		} catch (LockedException $e) {
			throw new FileLocked('File ' . $fileName . ' is locked', 0, $e);
		}
	}

	private static function fileMatchesHash(File $file, int $size, string $sha256): bool {
		if ($file->getSize() !== $size) {
			return false;
		}
		$handle = $file->fopen('rb');
		if ($handle === false) {
			return false;
		}
		try {
			$ctx = hash_init('sha256');
			hash_update_stream($ctx, $handle);
			return hash_equals($sha256, hash_final($ctx));
		} finally {
			fclose($handle);
		}
	}

	public static function sanitizeAttachmentName(string $raw): string {
		$base = str_replace(['/', '\\', "\0"], '_', trim($raw));
		$base = (string)preg_replace('/[\x00-\x1F\x7F]+/u', '', $base);
		$base = ltrim($base, '.');
		$base = trim($base);
		if ($base === '' || $base === '.' || $base === '..') {
			return 'attachment';
		}
		if (mb_strlen($base) <= 150) {
			return $base;
		}
		$dot = strrpos($base, '.');
		if ($dot !== false && $dot > 0 && strlen($base) - $dot <= 16) {
			$ext = substr($base, $dot);
			$stem = mb_substr(substr($base, 0, $dot), 0, max(1, 150 - mb_strlen($ext)));
			return $stem . $ext;
		}
		return mb_substr($base, 0, 150);
	}

	private static function withHashSuffix(string $name, string $hash): string {
		$dot = strrpos($name, '.');
		if ($dot !== false && $dot > 0 && strlen($name) - $dot <= 16) {
			$stem = substr($name, 0, $dot);
			$ext = substr($name, $dot);
			return mb_substr($stem, 0, max(1, 150 - mb_strlen($ext) - strlen($hash) - 1)) . '-' . $hash . $ext;
		}
		return mb_substr($name, 0, max(1, 150 - strlen($hash) - 1)) . '-' . $hash;
	}

	/**
	 * The storage's quota wrapper does not refuse a write that is too big: it truncates it or
	 * fails with a generic error (NotEnoughSpaceException is rare), so the room is checked first.
	 *
	 * @throws QuotaExceeded
	 */
	private static function assertFits(Folder $folder, int|float $growth): void {
		$free = $folder->getFreeSpace();
		// Negative or false: unlimited or not known (FileInfo::SPACE_*).
		/** @psalm-suppress RedundantConditionGivenDocblockType Older OCP stubs omit false from getFreeSpace() */
		if ($free !== false && $free >= 0 && $growth > $free) {
			throw new QuotaExceeded('Needs ' . $growth . ' bytes, ' . $free . ' are free');
		}
	}

	/** The photo's file, or null when it was deleted (or moved out of reach) in Files. */
	public function find(string $userId, ?int $fileId): ?File {
		if ($fileId === null) {
			return null;
		}
		try {
			$node = $this->userFolder($userId)->getFirstNodeById($fileId);
		} catch (NotFoundException|NotPermittedException) {
			return null;
		}
		return $node instanceof File ? $node : null;
	}

	/** The file's path inside the user's Files (no leading slash), or null when the file is gone. */
	public function relativePath(string $userId, ?int $fileId): ?string {
		$file = $this->find($userId, $fileId);
		if ($file === null) {
			return null;
		}
		return ltrim((string)$this->userFolder($userId)->getRelativePath($file->getPath()), '/');
	}

	/** Whether the file is an image, by the type Nextcloud detected for it. */
	public static function isImage(File $file): bool {
		return str_starts_with($file->getMimetype(), 'image/');
	}

	/** The file at a path inside the user's Files, or null when there is none. */
	public function findByPath(string $userId, string $path): ?File {
		try {
			$node = $this->userFolder($userId)->get($path);
		} catch (NotFoundException|NotPermittedException) {
			return null;
		}
		return $node instanceof File ? $node : null;
	}

	/**
	 * Moves the file to the trash bin (files_trashbin wraps the user's storage; without it the
	 * file is deleted). Best effort: failures are logged.
	 */
	public function trash(string $userId, int $fileId): void {
		try {
			$this->find($userId, $fileId)?->delete();
		} catch (\Throwable $e) {
			$this->logger->warning('Could not remove photo file {fileId} of {userId}: {message}', [
				'app' => 'tripbook',
				'fileId' => $fileId,
				'userId' => $userId,
				'message' => $e->getMessage(),
				'exception' => $e,
			]);
		}
	}

	/**
	 * trash() once the current transaction commits (dropped if it rolls back).
	 *
	 * @param list<int> $fileIds
	 */
	public function trashAfterCommit(string $userId, array $fileIds): void {
		if ($fileIds === []) {
			return;
		}
		$this->afterCommit->defer(function () use ($userId, $fileIds): void {
			foreach ($fileIds as $fileId) {
				$this->trash($userId, $fileId);
			}
		});
	}

	/**
	 * API array of a photo; `fileId` is null when the file no longer exists in Files.
	 * Costs one file-cache lookup per photo with a file.
	 *
	 * @return array<string, mixed>
	 */
	public function toArray(Photo $photo): array {
		$data = Serializer::toArray($photo);
		if (!$photo->deleted && $photo->fileId !== null && $this->find($photo->userId, $photo->fileId) === null) {
			$data['fileId'] = null;
		}
		return $data;
	}

	/** `<photo_folder>` in the user's Files, created with its .nomedia marker if missing. */
	private function photoFolder(string $userId): Folder {
		$path = $this->states->find($userId)?->photoFolder ?? 'Tripbook';
		$folder = self::ensureFolder($this->userFolder($userId), $path);
		if (!$folder->nodeExists(self::NOMEDIA)) {
			$folder->newFile(self::NOMEDIA);
		}
		return $folder;
	}

	/**
	 * Gets or creates a (nested) folder. Not Folder::getOrCreateFolder(): in NC 35 it fails on
	 * the lazy user folder of a user whose `files` folder does not exist yet (never logged in),
	 * creates only the last path segment, and falls back to "name (1)" when a file is in the way.
	 *
	 * @throws QuotaExceeded
	 * @throws NotPermittedException
	 */
	private static function ensureFolder(Folder $folder, string $path): Folder {
		foreach (explode('/', $path) as $segment) {
			if ($segment === '' || $segment === '.') {
				continue;
			}
			if ($segment === '..') {
				throw new NotPermittedException('Invalid photo folder ' . $path);
			}
			if (!$folder->nodeExists($segment)) {
				$folder = self::createFolder($folder, $segment);
				continue;
			}
			$node = $folder->get($segment);
			if (!$node instanceof Folder) {
				throw new NotPermittedException('A file is in the way of photo folder ' . $path);
			}
			$folder = $node;
		}
		return $folder;
	}

	/**
	 * @throws QuotaExceeded the parent has no free space at all (creating a folder is refused as "not permitted")
	 * @throws NotPermittedException
	 */
	private static function createFolder(Folder $parent, string $name): Folder {
		try {
			return $parent->newFolder($name);
		} catch (NotPermittedException $e) {
			if ($parent->getFreeSpace() === 0) {
				throw new QuotaExceeded('No room for folder ' . $name, 0, $e);
			}
			throw $e;
		}
	}

	private function userFolder(string $userId): Folder {
		return $this->userFolders[$userId] ??= $this->rootFolder->getUserFolder($userId);
	}
}
