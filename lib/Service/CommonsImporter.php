<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

use OCA\Tripbook\Db\Photo;
use OCA\Tripbook\Db\PhotoRepository;
use OCA\Tripbook\Db\PlaceRepository;
use OCA\Tripbook\Exception\NotFound;
use OCA\Tripbook\Exception\TooLarge;
use OCA\Tripbook\Exception\UpstreamFailed;
use OCA\Tripbook\Exception\ValidationFailed;
use OCA\Tripbook\Http\FileDownloader;
use OCA\Tripbook\Sync\ApplyResult;
use OCA\Tripbook\Sync\EntityType;
use OCA\Tripbook\Sync\EntityWriter;
use OCA\Tripbook\Sync\Mutation;
use OCA\Tripbook\Sync\Uuid;
use OCA\Tripbook\Sync\Validator\PhotoValidator;
use OCA\Tripbook\Sync\Validator\UrlField;

/**
 * Adds a photo suggested by the autofill to a place: the server downloads it from Wikimedia
 * Commons and stores it as the place's last photo, crediting author and license as the CC
 * licenses require.
 *
 * The URL comes from the client, so only https://upload.wikimedia.org is fetched (no SSRF),
 * at most PhotoService::MAX_BYTES, and only content that is an accepted image type is kept.
 *
 * @psalm-type CommonsPhoto = array{fullUrl: string, pageUrl: string, author: string, license: string}
 */
final class CommonsImporter {
	public const string HOST = 'upload.wikimedia.org';

	/** URL parts an image URL may have: no credentials, port or fragment. */
	private const array URL_PARTS = ['scheme', 'host', 'path', 'query'];
	/** Enough of the start of a file to recognize its type. */
	private const int SNIFF_BYTES = 4096;

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly PlaceRepository $places,
		private readonly PhotoRepository $photos,
		private readonly PhotoValidator $validator,
		private readonly EntityWriter $writer,
		private readonly PhotoService $photoService,
		private readonly FileDownloader $downloader,
	) {
	}

	/**
	 * @param CommonsPhoto $suggestion pageUrl becomes the photo's sourceUrl
	 * @throws ValidationFailed the URL is not on upload.wikimedia.org, a field is invalid, or the file is not an accepted image
	 * @throws NotFound unknown, deleted or other user's place
	 * @throws TooLarge the file is larger than PhotoService::MAX_BYTES
	 * @throws UpstreamFailed the download failed
	 */
	public function import(string $userId, string $placeId, array $suggestion): Photo {
		$fields = $this->photoFields($placeId, $suggestion);
		// Before downloading, so that no request leaves for a place the user cannot add to.
		$place = $this->places->findOwned($userId, $placeId);
		if ($place === null || $place->deleted) {
			throw new NotFound('Place ' . $placeId . ' not found');
		}

		$content = $this->downloader->download($suggestion['fullUrl'], PhotoService::MAX_BYTES);
		try {
			$mime = self::imageType($content);
			$photoId = $this->createPhoto($userId, $placeId, $fields);
			return $this->storeContentOrDelete($userId, $photoId, $mime, $content);
		} finally {
			// storeContent() closes the stream it stores; close it on the other paths.
			/** @psalm-suppress RedundantCondition psalm cannot know that storeContent() closed it */
			if (is_resource($content)) {
				fclose($content);
			}
		}
	}

	/**
	 * @param CommonsPhoto $suggestion
	 * @return array<string, mixed> valid photo fields
	 * @throws ValidationFailed
	 */
	private function photoFields(string $placeId, array $suggestion): array {
		if (!self::isImageUrl($suggestion['fullUrl'])) {
			throw new ValidationFailed(['fullUrl' => 'must be an https URL on ' . self::HOST]);
		}
		$license = trim($suggestion['license']);
		if ($license === '') {
			throw new ValidationFailed(['license' => 'required: the photo must be credited']);
		}
		$author = trim($suggestion['author']);
		return $this->validator->validate([
			'placeId' => $placeId,
			'attribution' => $author === '' ? $license : $author . ', ' . $license,
			'sourceUrl' => $suggestion['pageUrl'],
		], null);
	}

	private static function isImageUrl(string $url): bool {
		try {
			UrlField::validate($url);
		} catch (\DomainException) {
			return false;
		}
		$parts = parse_url($url);
		return is_array($parts)
			&& ($parts['scheme'] ?? null) === 'https'
			&& ($parts['host'] ?? null) === self::HOST
			&& array_diff_key($parts, array_flip(self::URL_PARTS)) === [];
	}

	/**
	 * The type of the content by its bytes (what the server sent is not trusted).
	 *
	 * @param resource $content rewound again afterwards
	 * @throws ValidationFailed when it is not an accepted image type
	 */
	private static function imageType($content): string {
		$head = fread($content, self::SNIFF_BYTES);
		rewind($content);
		$mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($head === false ? '' : $head);
		if (!is_string($mime) || !isset(PhotoFiles::EXTENSIONS[$mime])) {
			throw new ValidationFailed(['fullUrl' => 'must be an image of type ' . implode(', ', array_keys(PhotoFiles::EXTENSIONS))]);
		}
		return $mime;
	}

	/**
	 * @param array<string, mixed> $fields validated photo fields
	 * @throws NotFound the place was deleted meanwhile
	 */
	private function createPhoto(string $userId, string $placeId, array $fields): string {
		$id = Uuid::v7();
		$fields['position'] = count($this->photos->findLiveByPlace($userId, $placeId));
		$result = $this->writer->apply($userId, new Mutation(EntityType::Photo->value, $id, Mutation::UPSERT, null, $fields));
		// The fields are valid and the id is new: a rejection means that the place is gone.
		if ($result->status !== ApplyResult::APPLIED) {
			throw new NotFound('Place ' . $placeId . ' not found');
		}
		return $id;
	}

	/**
	 * A photo without content is of no use: if storing fails, the new photo is deleted again.
	 *
	 * @param resource $content
	 */
	private function storeContentOrDelete(string $userId, string $photoId, string $mime, $content): Photo {
		try {
			return $this->photoService->storeContent($userId, $photoId, $mime, $content);
		} catch (\Throwable $e) {
			$this->writer->apply($userId, new Mutation(EntityType::Photo->value, $photoId, Mutation::DELETE, null, []));
			throw $e;
		}
	}
}
