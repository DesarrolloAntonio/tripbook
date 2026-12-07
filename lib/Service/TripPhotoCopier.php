<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

use OCA\Tripbook\Db\Photo;
use OCA\Tripbook\Db\PlaceRepository;
use OCA\Tripbook\Exception\NotFound;
use OCA\Tripbook\Exception\TooLarge;
use OCA\Tripbook\Exception\ValidationFailed;
use OCA\Tripbook\Sync\Validator\PhotoValidator;
use OCP\Files\File;
use OCP\Files\NotFoundException;
use OCP\Files\NotPermittedException;
use OCP\Lock\LockedException;

/**
 * Makes a photo of a trip a photo of a place too: the place gets a copy of the image in the
 * photo folder. The file of the trip photo is only read, never moved or changed.
 */
final class TripPhotoCopier {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly PlaceRepository $places,
		private readonly TripPhotos $tripPhotos,
		private readonly PhotoValidator $validator,
		private readonly PlacePhotoAdder $adder,
	) {
	}

	/**
	 * @throws NotFound the place or the trip photo is not a live row of the user, or its file is gone
	 * @throws ValidationFailed the file is not an image of an accepted type
	 * @throws TooLarge the file is larger than PhotoService::MAX_BYTES
	 */
	public function copy(string $userId, string $placeId, string $tripPhotoId): Photo {
		$place = $this->places->findOwned($userId, $placeId);
		if ($place === null || $place->deleted) {
			throw new NotFound('Place ' . $placeId . ' not found');
		}
		$file = $this->tripPhotos->file($userId, $tripPhotoId);
		$mime = self::imageType($file);
		$fields = $this->validator->validate(['placeId' => $placeId], null);
		return $this->adder->add($userId, $placeId, $fields, $mime, self::open($file, $tripPhotoId));
	}

	/**
	 * @throws ValidationFailed
	 * @throws TooLarge
	 */
	private static function imageType(File $file): string {
		$mime = $file->getMimeType();
		if (!isset(PhotoFiles::EXTENSIONS[$mime])) {
			throw new ValidationFailed(['tripPhotoId' => 'must be an image of type ' . implode(', ', array_keys(PhotoFiles::EXTENSIONS))]);
		}
		if ($file->getSize() > PhotoService::MAX_BYTES) {
			throw new TooLarge('The photo is larger than ' . PhotoService::MAX_BYTES . ' bytes');
		}
		return $mime;
	}

	/**
	 * @return resource
	 * @throws NotFound the file cannot be read (any more)
	 */
	private static function open(File $file, string $tripPhotoId) {
		try {
			$content = $file->fopen('rb');
		} catch (NotFoundException|NotPermittedException|LockedException $e) {
			throw new NotFound('The file of trip photo ' . $tripPhotoId . ' cannot be read', 0, $e);
		}
		if (!is_resource($content)) {
			throw new NotFound('The file of trip photo ' . $tripPhotoId . ' cannot be read');
		}
		return $content;
	}
}
