<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

use OCA\Tripbook\Db\Photo;
use OCA\Tripbook\Db\PhotoRepository;
use OCA\Tripbook\Exception\NotFound;
use OCA\Tripbook\Sync\ApplyResult;
use OCA\Tripbook\Sync\EntityType;
use OCA\Tripbook\Sync\EntityWriter;
use OCA\Tripbook\Sync\Mutation;
use OCA\Tripbook\Sync\Uuid;

/**
 * Adds to a place a photo whose image the server has at hand (downloaded, or copied from the
 * user's Files): the photo is created as the last one of the place and gets its content.
 */
final class PlacePhotoAdder {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly PhotoRepository $photos,
		private readonly EntityWriter $writer,
		private readonly PhotoService $photoService,
	) {
	}

	/**
	 * @param array<string, mixed> $fields validated photo fields, `placeId` among them
	 * @param string $mime a key of PhotoFiles::EXTENSIONS
	 * @param resource $content at most PhotoService::MAX_BYTES; closed once it is stored
	 * @throws NotFound unknown, deleted or other user's place
	 */
	public function add(string $userId, string $placeId, array $fields, string $mime, $content): Photo {
		$photoId = $this->create($userId, $placeId, $fields);
		// A photo without content is of no use: if storing fails, it is deleted again.
		try {
			return $this->photoService->storeContent($userId, $photoId, $mime, $content);
		} catch (\Throwable $e) {
			$this->writer->apply($userId, new Mutation(EntityType::Photo->value, $photoId, Mutation::DELETE, null, []));
			throw $e;
		}
	}

	/**
	 * @param array<string, mixed> $fields
	 * @throws NotFound
	 */
	private function create(string $userId, string $placeId, array $fields): string {
		$id = Uuid::v7();
		$fields['position'] = count($this->photos->findLiveByPlace($userId, $placeId));
		$result = $this->writer->apply($userId, new Mutation(EntityType::Photo->value, $id, Mutation::UPSERT, null, $fields));
		// The fields are valid and the id is new: a rejection means that the place is gone.
		if ($result->status !== ApplyResult::APPLIED) {
			throw new NotFound('Place ' . $placeId . ' not found');
		}
		return $id;
	}
}
