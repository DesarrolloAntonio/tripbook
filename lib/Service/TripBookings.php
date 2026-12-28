<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

use OCA\Tripbook\Db\TripBooking;
use OCA\Tripbook\Db\TripBookingRepository;
use OCA\Tripbook\Db\TripRepository;
use OCA\Tripbook\Exception\FileLocked;
use OCA\Tripbook\Exception\NotFound;
use OCA\Tripbook\Exception\QuotaExceeded;
use OCA\Tripbook\Exception\ValidationFailed;
use OCA\Tripbook\ResponseDefinitions;
use OCA\Tripbook\Sync\ApplyResult;
use OCA\Tripbook\Sync\BookingGuard;
use OCA\Tripbook\Sync\EntityType;
use OCA\Tripbook\Sync\EntityWriter;
use OCA\Tripbook\Sync\Mutation;
use OCA\Tripbook\Sync\Serializer;
use OCA\Tripbook\Sync\Uuid;
use OCA\Tripbook\Sync\Validator\BookingValidator;
use OCP\Files\File;

/**
 * Manages per-trip lodging, transport and activity bookings with zero-copy Nextcloud Files
 * attachments.
 *
 * Every mutation flows through EntityWriter so REST and `/sync/push` share one validation,
 * versioning and tombstoning path. Deleting a booking never touches files in Nextcloud Files.
 *
 * @psalm-import-type TripbookBooking from ResponseDefinitions
 */
final class TripBookings {
	/** @var list<'lodging'|'flight'|'train'|'car'|'bus'|'ferry'|'activity'|'other'> */
	public const array KINDS = BookingValidator::KINDS;

	public const int MAX_TITLE_LENGTH = BookingValidator::MAX_TITLE_LENGTH;
	public const int MAX_LOCATION_LENGTH = BookingValidator::MAX_LOCATION_LENGTH;
	public const int MAX_PROVIDER_LENGTH = BookingValidator::MAX_PROVIDER_LENGTH;
	public const int MAX_CODE_LENGTH = BookingValidator::MAX_CODE_LENGTH;
	public const int MAX_URL_LENGTH = BookingValidator::MAX_URL_LENGTH;
	public const int MAX_NOTES_LENGTH = BookingValidator::MAX_NOTES_LENGTH;
	public const int MAX_ATTACHMENTS_PER_BOOKING = BookingValidator::MAX_ATTACHMENTS;
	public const int MAX_BOOKINGS_PER_TRIP = BookingGuard::MAX_BOOKINGS_PER_TRIP;

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly TripRepository $trips,
		private readonly TripBookingRepository $bookings,
		private readonly PhotoFiles $files,
		private readonly BookingAttachments $attachments,
		private readonly EntityWriter $writer,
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
			$this->bookings->findLiveByTrip($userId, $tripId),
		);
	}

	/**
	 * @param array<string, mixed> $fields
	 * @return TripbookBooking
	 * @throws NotFound|ValidationFailed
	 */
	public function create(string $userId, string $tripId, array $fields): array {
		$this->requireLiveTrip($userId, $tripId);
		$existing = $this->bookings->findLiveByTrip($userId, $tripId);
		$nextPos = $existing === [] ? 0 : (max(array_map(static fn (TripBooking $b): int => $b->position, $existing)) + 1);

		if (!array_key_exists('position', $fields) || $fields['position'] === null) {
			$fields['position'] = $nextPos;
		}
		$fields['tripId'] = $tripId;

		$result = $this->writer->apply($userId, new Mutation(
			EntityType::Booking->value,
			Uuid::v7(),
			Mutation::UPSERT,
			null,
			$fields,
		), true);

		$row = self::unwrapEntity($result);
		/** @var TripbookBooking */
		return $this->attachments->hydrateRow($userId, $row);
	}

	/**
	 * @param array<string, mixed> $fields
	 * @return TripbookBooking
	 * @throws NotFound|ValidationFailed
	 */
	public function update(string $userId, string $tripId, string $bookingId, array $fields): array {
		$this->requireLiveTrip($userId, $tripId);
		$current = $this->bookings->findOwnedInTrip($userId, $tripId, $bookingId);
		if ($current === null) {
			throw new NotFound('Booking not found');
		}

		$result = $this->writer->apply($userId, new Mutation(
			EntityType::Booking->value,
			$bookingId,
			Mutation::UPSERT,
			$current->version,
			$fields,
		), true);

		$row = self::unwrapEntity($result);
		/** @var TripbookBooking */
		return $this->attachments->hydrateRow($userId, $row);
	}

	/**
	 * Soft-deletes a booking and returns the tombstone version. Attached Nextcloud Files stay
	 * untouched.
	 *
	 * @throws NotFound
	 */
	public function delete(string $userId, string $tripId, string $bookingId): int {
		$this->requireLiveTrip($userId, $tripId);
		$current = $this->bookings->findOwnedInTrip($userId, $tripId, $bookingId);
		if ($current === null) {
			throw new NotFound('Booking not found');
		}

		$result = $this->writer->apply($userId, new Mutation(
			EntityType::Booking->value,
			$bookingId,
			Mutation::DELETE,
			null,
			[],
		));
		return $result->version ?? $current->version;
	}

	/**
	 * Resolves a Nextcloud File attached to a specific live booking of the user.
	 *
	 * @throws NotFound when the trip, booking, attachment link or file is missing/not owned
	 */
	public function findAttachmentFile(string $userId, string $tripId, string $bookingId, int $fileId): File {
		$this->requireLiveTrip($userId, $tripId);
		$booking = $this->bookings->findOwnedInTrip($userId, $tripId, $bookingId);
		if ($booking === null || !in_array($fileId, $booking->fileIds, true)) {
			throw new NotFound('Attachment not found');
		}
		$file = $this->files->find($userId, $fileId);
		if ($file === null) {
			throw new NotFound('Attachment file not found');
		}
		return $file;
	}

	/**
	 * Stores raw attachment bytes in Nextcloud Files (idempotently by name + SHA-256) and links
	 * the file to the booking through EntityWriter.
	 *
	 * @param resource $stream rewound stream of bytes
	 * @return TripbookBooking
	 * @throws NotFound|ValidationFailed|QuotaExceeded|FileLocked
	 */
	public function uploadAttachment(
		string $userId,
		string $tripId,
		string $bookingId,
		string $fileName,
		$stream,
		string $sha256,
	): array {
		$this->requireLiveTrip($userId, $tripId);
		$booking = $this->bookings->findOwnedInTrip($userId, $tripId, $bookingId);
		if ($booking === null) {
			throw new NotFound('Booking not found');
		}

		$file = $this->files->storeBookingAttachment($userId, $bookingId, $fileName, $stream, $sha256);
		$fileId = $file->getId();

		// Re-read the booking after filesystem I/O and link idempotently.
		$fresh = $this->bookings->findOwnedInTrip($userId, $tripId, $bookingId);
		if ($fresh === null) {
			throw new NotFound('Booking not found');
		}
		if (in_array($fileId, $fresh->fileIds, true)) {
			return $this->toArray($userId, $fresh);
		}

		$result = $this->writer->apply($userId, new Mutation(
			EntityType::Booking->value,
			$bookingId,
			Mutation::UPSERT,
			$fresh->version,
			['fileIds' => [...$fresh->fileIds, $fileId]],
		), true);

		$row = self::unwrapEntity($result);
		/** @var TripbookBooking */
		return $this->attachments->hydrateRow($userId, $row);
	}

	/** @throws NotFound */
	private function requireLiveTrip(string $userId, string $tripId): void {
		$trip = $this->trips->findOwned($userId, $tripId);
		if ($trip === null || $trip->deleted) {
			throw new NotFound('Trip not found');
		}
	}

	/**
	 * @return array<string, mixed>
	 * @throws NotFound|ValidationFailed
	 */
	private static function unwrapEntity(ApplyResult $result): array {
		if ($result->status === ApplyResult::APPLIED && is_array($result->server)) {
			return $result->server;
		}
		if ($result->reason === ApplyResult::REASON_VALIDATION) {
			/** @var array<string, string> $errors */
			$errors = is_array($result->server) && is_array($result->server['errors'] ?? null)
				? $result->server['errors']
				: ['fields' => 'invalid'];
			throw new ValidationFailed($errors);
		}
		throw new NotFound('Booking not found');
	}

	/** @return TripbookBooking */
	private function toArray(string $userId, TripBooking $booking): array {
		/** @var TripbookBooking */
		return $this->attachments->hydrateRow($userId, Serializer::toArray($booking));
	}
}
