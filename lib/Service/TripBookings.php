<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

use OCA\Tripbook\Db\TripBooking;
use OCA\Tripbook\Db\TripBookingRepository;
use OCA\Tripbook\Db\TripRepository;
use OCA\Tripbook\Exception\NotFound;
use OCA\Tripbook\Exception\ValidationFailed;
use OCA\Tripbook\ResponseDefinitions;
use OCA\Tripbook\Sync\Uuid;

/**
 * Manages per-trip lodging, transport and activity bookings with zero-copy links to Nextcloud Files.
 *
 * @psalm-import-type TripbookBooking from ResponseDefinitions
 * @psalm-import-type TripbookBookingAttachment from ResponseDefinitions
 */
final class TripBookings {
	public const array KINDS = ['lodging', 'flight', 'train', 'car', 'bus', 'ferry', 'activity', 'other'];
	public const int MAX_TITLE_LENGTH = 200;
	public const int MAX_LOCATION_LENGTH = 255;
	public const int MAX_PROVIDER_LENGTH = 120;
	public const int MAX_CODE_LENGTH = 120;
	public const int MAX_URL_LENGTH = 2048;
	public const int MAX_NOTES_LENGTH = 10_000;
	public const int MAX_ATTACHMENTS_PER_BOOKING = 20;
	public const int MAX_BOOKINGS_PER_TRIP = 200;

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly TripRepository $trips,
		private readonly TripBookingRepository $bookings,
		private readonly PhotoFiles $files,
	) {
	}

	/**
	 * @return list<TripbookBooking>
	 * @throws NotFound
	 */
	public function listBookings(string $userId, string $tripId): array {
		$this->requireLiveTrip($userId, $tripId);
		return array_map(
			fn (TripBooking $booking): array => $this->toArray($userId, $booking),
			$this->bookings->findByTrip($userId, $tripId),
		);
	}

	/**
	 * @param array<string, mixed> $fields
	 * @return TripbookBooking
	 * @throws NotFound|ValidationFailed
	 */
	public function create(string $userId, string $tripId, array $fields): array {
		$this->requireLiveTrip($userId, $tripId);
		$existing = $this->bookings->findByTrip($userId, $tripId);
		if (count($existing) >= self::MAX_BOOKINGS_PER_TRIP) {
			throw new ValidationFailed(['bookings' => 'trip cannot have more than ' . self::MAX_BOOKINGS_PER_TRIP . ' bookings']);
		}

		$clean = self::validateFields($fields);
		$this->verifyOwnedFiles($userId, $clean['fileIds']);

		$now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
		$nextPos = $existing === [] ? 0 : (max(array_map(static fn (TripBooking $b): int => $b->position, $existing)) + 1);

		$booking = new TripBooking();
		$booking->id = Uuid::v7();
		$booking->userId = $userId;
		$booking->tripId = $tripId;
		$booking->kind = $clean['kind'];
		$booking->title = $clean['title'];
		$booking->startDate = $clean['startDate'];
		$booking->startTime = $clean['startTime'];
		$booking->endDate = $clean['endDate'];
		$booking->endTime = $clean['endTime'];
		$booking->location = $clean['location'];
		$booking->provider = $clean['provider'];
		$booking->confirmationCode = $clean['confirmationCode'];
		$booking->url = $clean['url'];
		$booking->notes = $clean['notes'];
		$booking->fileIds = json_encode($clean['fileIds'], JSON_THROW_ON_ERROR);
		$booking->position = $nextPos;
		$booking->createdAt = $now;
		$booking->updatedAt = $now;
		$this->bookings->insert($booking);

		return $this->toArray($userId, $booking);
	}

	/**
	 * @param array<string, mixed> $fields
	 * @return TripbookBooking
	 * @throws NotFound|ValidationFailed
	 */
	public function update(string $userId, string $tripId, string $bookingId, array $fields): array {
		$this->requireLiveTrip($userId, $tripId);
		$booking = $this->bookings->findOwned($userId, $tripId, $bookingId);
		if ($booking === null) {
			throw new NotFound('Booking not found');
		}

		$previousFileIds = self::decodeFileIds($booking->fileIds);
		$merged = [
			'kind' => array_key_exists('kind', $fields) ? $fields['kind'] : $booking->kind,
			'title' => array_key_exists('title', $fields) ? $fields['title'] : $booking->title,
			'startDate' => array_key_exists('startDate', $fields) ? $fields['startDate'] : $booking->startDate,
			'startTime' => array_key_exists('startTime', $fields) ? $fields['startTime'] : $booking->startTime,
			'endDate' => array_key_exists('endDate', $fields) ? $fields['endDate'] : $booking->endDate,
			'endTime' => array_key_exists('endTime', $fields) ? $fields['endTime'] : $booking->endTime,
			'location' => array_key_exists('location', $fields) ? $fields['location'] : $booking->location,
			'provider' => array_key_exists('provider', $fields) ? $fields['provider'] : $booking->provider,
			'confirmationCode' => array_key_exists('confirmationCode', $fields) ? $fields['confirmationCode'] : $booking->confirmationCode,
			'url' => array_key_exists('url', $fields) ? $fields['url'] : $booking->url,
			'notes' => array_key_exists('notes', $fields) ? $fields['notes'] : $booking->notes,
			'fileIds' => array_key_exists('fileIds', $fields) ? $fields['fileIds'] : $previousFileIds,
		];

		$clean = self::validateFields($merged);
		// Verify any newly added file IDs belong to this user; already-linked missing files stay editable.
		$newlyAdded = array_values(array_diff($clean['fileIds'], $previousFileIds));
		if ($newlyAdded !== []) {
			$this->verifyOwnedFiles($userId, $newlyAdded);
		}

		$booking->kind = $clean['kind'];
		$booking->title = $clean['title'];
		$booking->startDate = $clean['startDate'];
		$booking->startTime = $clean['startTime'];
		$booking->endDate = $clean['endDate'];
		$booking->endTime = $clean['endTime'];
		$booking->location = $clean['location'];
		$booking->provider = $clean['provider'];
		$booking->confirmationCode = $clean['confirmationCode'];
		$booking->url = $clean['url'];
		$booking->notes = $clean['notes'];
		$booking->fileIds = json_encode($clean['fileIds'], JSON_THROW_ON_ERROR);
		$booking->updatedAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
		$this->bookings->update($booking);

		return $this->toArray($userId, $booking);
	}

	/** @throws NotFound */
	public function delete(string $userId, string $tripId, string $bookingId): void {
		$this->requireLiveTrip($userId, $tripId);
		$booking = $this->bookings->findOwned($userId, $tripId, $bookingId);
		if ($booking === null) {
			throw new NotFound('Booking not found');
		}
		// Zero-copy: deleting the booking never touches the user's files in Nextcloud Files.
		$this->bookings->delete($booking);
	}

	/**
	 * @param array<string, mixed> $fields
	 * @return array{
	 *     kind: 'lodging'|'flight'|'train'|'car'|'bus'|'ferry'|'activity'|'other',
	 *     title: string,
	 *     startDate: ?string,
	 *     startTime: ?string,
	 *     endDate: ?string,
	 *     endTime: ?string,
	 *     location: ?string,
	 *     provider: ?string,
	 *     confirmationCode: ?string,
	 *     url: ?string,
	 *     notes: ?string,
	 *     fileIds: list<int>,
	 * }
	 * @throws ValidationFailed
	 */
	public static function validateFields(array $fields): array {
		$errors = [];

		/** @var mixed $rawKind */
		$rawKind = $fields['kind'] ?? 'other';
		$kind = is_string($rawKind) ? trim($rawKind) : '';
		if (!in_array($kind, self::KINDS, true)) {
			$errors['kind'] = 'must be one of: ' . implode(', ', self::KINDS);
			$kind = 'other';
		}

		/** @var mixed $rawTitle */
		$rawTitle = $fields['title'] ?? '';
		$title = is_string($rawTitle) ? trim($rawTitle) : '';
		if ($title === '' || mb_strlen($title) > self::MAX_TITLE_LENGTH) {
			$errors['title'] = 'must be between 1 and ' . self::MAX_TITLE_LENGTH . ' characters';
		}

		$startDate = self::optionalDate($fields['startDate'] ?? null, 'startDate', $errors);
		$endDate = self::optionalDate($fields['endDate'] ?? null, 'endDate', $errors);
		if ($startDate !== null && $endDate !== null && $endDate < $startDate) {
			$errors['endDate'] = 'must be on or after startDate';
		}

		$startTime = self::optionalTime($fields['startTime'] ?? null, 'startTime', $errors);
		$endTime = self::optionalTime($fields['endTime'] ?? null, 'endTime', $errors);

		$location = self::optionalText($fields['location'] ?? null, 'location', self::MAX_LOCATION_LENGTH, $errors);
		$provider = self::optionalText($fields['provider'] ?? null, 'provider', self::MAX_PROVIDER_LENGTH, $errors);
		$confirmationCode = self::optionalText($fields['confirmationCode'] ?? null, 'confirmationCode', self::MAX_CODE_LENGTH, $errors);
		$notes = self::optionalText($fields['notes'] ?? null, 'notes', self::MAX_NOTES_LENGTH, $errors);

		$url = self::optionalText($fields['url'] ?? null, 'url', self::MAX_URL_LENGTH, $errors);
		if ($url !== null) {
			$scheme = parse_url($url, PHP_URL_SCHEME);
			$host = parse_url($url, PHP_URL_HOST);
			if (!in_array(strtolower((string)$scheme), ['http', 'https'], true) || !is_string($host) || $host === '') {
				$errors['url'] = 'must be an http or https URL';
			}
		}

		$fileIds = self::parseFileIds($fields['fileIds'] ?? [], $errors);

		if ($errors !== []) {
			throw new ValidationFailed($errors);
		}

		return [
			'kind' => $kind,
			'title' => $title,
			'startDate' => $startDate,
			'startTime' => $startTime,
			'endDate' => $endDate,
			'endTime' => $endTime,
			'location' => $location,
			'provider' => $provider,
			'confirmationCode' => $confirmationCode,
			'url' => $url,
			'notes' => $notes,
			'fileIds' => $fileIds,
		];
	}

	/**
	 * @param array<string, string> $errors
	 */
	private static function optionalDate(mixed $raw, string $field, array &$errors): ?string {
		if ($raw === null || $raw === '') {
			return null;
		}
		if (!is_string($raw) || preg_match('/^(\d{4})-(\d{2})-(\d{2})\z/', trim($raw), $match) !== 1) {
			$errors[$field] = 'must be YYYY-MM-DD';
			return null;
		}
		if (!checkdate((int)$match[2], (int)$match[3], (int)$match[1])) {
			$errors[$field] = 'must be a real calendar date';
			return null;
		}
		return trim($raw);
	}

	/**
	 * @param array<string, string> $errors
	 */
	private static function optionalTime(mixed $raw, string $field, array &$errors): ?string {
		if ($raw === null || $raw === '') {
			return null;
		}
		if (!is_string($raw) || preg_match('/^([01]\d|2[0-3]):([0-5]\d)\z/', trim($raw)) !== 1) {
			$errors[$field] = 'must be HH:MM (24-hour)';
			return null;
		}
		return trim($raw);
	}

	/**
	 * @param array<string, string> $errors
	 */
	private static function optionalText(mixed $raw, string $field, int $maxLength, array &$errors): ?string {
		if ($raw === null) {
			return null;
		}
		if (!is_string($raw)) {
			$errors[$field] = 'must be a string';
			return null;
		}
		$trimmed = trim($raw);
		if ($trimmed === '') {
			return null;
		}
		if (mb_strlen($trimmed) > $maxLength) {
			$errors[$field] = 'must be at most ' . $maxLength . ' characters';
			return null;
		}
		return $trimmed;
	}

	/**
	 * @param array<string, string> $errors
	 * @return list<int>
	 */
	private static function parseFileIds(mixed $raw, array &$errors): array {
		if ($raw === null) {
			return [];
		}
		if (!is_array($raw)) {
			$errors['fileIds'] = 'must be a list of file ids';
			return [];
		}
		$unique = [];
		/** @var mixed $entry */
		foreach ($raw as $entry) {
			if (!is_int($entry) || $entry <= 0) {
				$errors['fileIds'] = 'must contain positive integer file ids';
				return [];
			}
			$unique[$entry] = $entry;
		}
		$ids = array_values($unique);
		if (count($ids) > self::MAX_ATTACHMENTS_PER_BOOKING) {
			$errors['fileIds'] = 'cannot attach more than ' . self::MAX_ATTACHMENTS_PER_BOOKING . ' files';
			return [];
		}
		return $ids;
	}

	/**
	 * @param list<int> $fileIds
	 * @throws ValidationFailed
	 */
	private function verifyOwnedFiles(string $userId, array $fileIds): void {
		foreach ($fileIds as $fileId) {
			if ($this->files->find($userId, $fileId) === null) {
				throw new ValidationFailed(['fileIds' => 'file ' . $fileId . ' not found in your Files']);
			}
		}
	}

	/** @throws NotFound */
	private function requireLiveTrip(string $userId, string $tripId): void {
		$trip = $this->trips->findOwned($userId, $tripId);
		if ($trip === null || $trip->deleted) {
			throw new NotFound('Trip not found');
		}
	}

	/** @return list<int> */
	private static function decodeFileIds(string $raw): array {
		/** @var mixed $decoded */
		$decoded = json_decode($raw, true);
		if (!is_array($decoded)) {
			return [];
		}
		$ids = [];
		/** @var mixed $entry */
		foreach ($decoded as $entry) {
			if (is_int($entry) && $entry > 0) {
				$ids[] = $entry;
			}
		}
		return $ids;
	}

	/** @return TripbookBooking */
	private function toArray(string $userId, TripBooking $booking): array {
		/** @var list<TripbookBookingAttachment> $attachments */
		$attachments = [];
		foreach (self::decodeFileIds($booking->fileIds) as $fileId) {
			$file = $this->files->find($userId, $fileId);
			$attachments[] = $file === null
				? ['fileId' => $fileId, 'name' => '', 'mime' => null, 'missing' => true]
				: ['fileId' => $fileId, 'name' => $file->getName(), 'mime' => $file->getMimetype(), 'missing' => false];
		}

		$kind = in_array($booking->kind, self::KINDS, true) ? $booking->kind : 'other';
		return [
			'id' => $booking->id,
			'tripId' => $booking->tripId,
			'kind' => $kind,
			'title' => $booking->title,
			'startDate' => $booking->startDate,
			'startTime' => $booking->startTime,
			'endDate' => $booking->endDate,
			'endTime' => $booking->endTime,
			'location' => $booking->location,
			'provider' => $booking->provider,
			'confirmationCode' => $booking->confirmationCode,
			'url' => $booking->url,
			'notes' => $booking->notes,
			'attachments' => $attachments,
			'position' => $booking->position,
			'createdAt' => $booking->createdAt->setTimezone(new \DateTimeZone('UTC'))->format(\DateTimeInterface::ATOM),
			'updatedAt' => $booking->updatedAt->setTimezone(new \DateTimeZone('UTC'))->format(\DateTimeInterface::ATOM),
		];
	}
}
