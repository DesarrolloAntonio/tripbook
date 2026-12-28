<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Sync\Validator;

use OCA\Tripbook\Db\SyncEntity;
use OCA\Tripbook\Db\TripBooking;
use OCA\Tripbook\Exception\ValidationFailed;
use OCA\Tripbook\Sync\Uuid;

/**
 * Pure (no DB / no Files) validation of trip booking fields.
 *
 * Times (`startTime`, `endTime`) are local to their respective departure/check-in and
 * arrival/check-out locations. For `flight` and `ferry` bookings, `endDate` may be up to one
 * calendar day before `startDate` to accommodate crossing the International Date Line.
 *
 * `startDate`, `startTime`, `endDate` and `endTime` are coupled for sync conflict detection:
 * a conflict on any one of the four widens to all four.
 *
 * Trip ownership, per-trip booking limit and ownership of newly added `fileIds` are enforced
 * by BookingGuard.
 */
final class BookingValidator implements EntityValidator {
	/** @var list<'lodging'|'flight'|'train'|'car'|'bus'|'ferry'|'activity'|'other'> */
	public const array KINDS = [
		'lodging',
		'flight',
		'train',
		'car',
		'bus',
		'ferry',
		'activity',
		'other',
	];

	/** Kinds that may cross the International Date Line (endDate up to 1 day before startDate). */
	private const array DATE_LINE_KINDS = ['flight', 'ferry'];

	public const int MAX_TITLE_LENGTH = 200;
	public const int MAX_LOCATION_LENGTH = 255;
	public const int MAX_PROVIDER_LENGTH = 120;
	public const int MAX_CODE_LENGTH = 120;
	public const int MAX_URL_LENGTH = 2048;
	public const int MAX_NOTES_LENGTH = 10000;
	public const int MAX_ATTACHMENTS = 20;
	public const int MAX_POSITION = 1_000_000;

	#[\Override]
	public function validate(array $fields, ?SyncEntity $current): array {
		if ($current !== null && !$current instanceof TripBooking) {
			throw new \InvalidArgumentException('BookingValidator only validates bookings');
		}

		$errors = [];
		$normalized = [];
		/** @psalm-suppress MixedAssignment */
		foreach ($fields as $field => $value) {
			try {
				$normalized[$field] = match ($field) {
					'tripId' => $this->tripId($value, $current),
					'kind' => $this->kind($value),
					'title' => $this->title($value),
					'startDate', 'endDate' => $this->optionalDate($value),
					'startTime', 'endTime' => $this->optionalTime($value),
					'location', 'endLocation' => $this->optionalText($value, self::MAX_LOCATION_LENGTH),
					'provider' => $this->optionalText($value, self::MAX_PROVIDER_LENGTH),
					'confirmationCode' => $this->optionalText($value, self::MAX_CODE_LENGTH),
					'url' => $this->optionalUrl($value),
					'notes' => $this->optionalText($value, self::MAX_NOTES_LENGTH),
					'fileIds' => $this->fileIds($value),
					'position' => $this->position($value),
					'attachments' => throw new \DomainException('is read-only'),
					default => throw new \DomainException('unknown field'),
				};
			} catch (\DomainException $e) {
				$errors[$field] = $e->getMessage();
			}
		}

		if ($current === null) {
			if (!array_key_exists('tripId', $fields)) {
				$errors['tripId'] = 'required';
			}
			if (!array_key_exists('title', $fields)) {
				$errors['title'] = 'required';
			}
		}

		if (!isset($errors['startDate']) && !isset($errors['endDate']) && !isset($errors['kind'])) {
			$this->checkDateOrder($normalized, $current, $errors);
		}

		if ($errors !== []) {
			throw new ValidationFailed($errors);
		}
		return $normalized;
	}

	#[\Override]
	public function defaults(): array {
		return [
			'kind' => 'other',
			'startDate' => null,
			'startTime' => null,
			'endDate' => null,
			'endTime' => null,
			'location' => null,
			'endLocation' => null,
			'provider' => null,
			'confirmationCode' => null,
			'url' => null,
			'notes' => null,
			'fileIds' => [],
			'position' => 0,
		];
	}

	#[\Override]
	public function coupledFields(): array {
		return [['startDate', 'startTime', 'endDate', 'endTime']];
	}

	private function tripId(mixed $value, ?TripBooking $current): string {
		if (!is_string($value) || !Uuid::isV7($value)) {
			throw new \DomainException('must be a lowercase UUID v7');
		}
		if ($current !== null && $value !== $current->tripId) {
			throw new \DomainException('cannot be changed');
		}
		return $value;
	}

	/** @return 'lodging'|'flight'|'train'|'car'|'bus'|'ferry'|'activity'|'other' */
	private function kind(mixed $value): string {
		if (!is_string($value)) {
			throw new \DomainException('must be one of: ' . implode(', ', self::KINDS));
		}
		$trimmed = trim($value);
		if (!in_array($trimmed, self::KINDS, true)) {
			throw new \DomainException('must be one of: ' . implode(', ', self::KINDS));
		}
		return $trimmed;
	}

	private function title(mixed $value): string {
		return NameField::trimmed($value, self::MAX_TITLE_LENGTH)
			?? throw new \DomainException('must be between 1 and ' . self::MAX_TITLE_LENGTH . ' characters');
	}

	private function optionalDate(mixed $value): ?string {
		if ($value === null || $value === '') {
			return null;
		}
		if (!is_string($value) || preg_match('/^(\d{4})-(\d{2})-(\d{2})\z/', trim($value), $match) !== 1) {
			throw new \DomainException('must be YYYY-MM-DD');
		}
		if (!checkdate((int)$match[2], (int)$match[3], (int)$match[1])) {
			throw new \DomainException('must be a real calendar date');
		}
		return trim($value);
	}

	private function optionalTime(mixed $value): ?string {
		if ($value === null || $value === '') {
			return null;
		}
		if (!is_string($value) || preg_match('/^([01]\d|2[0-3]):([0-5]\d)\z/', trim($value)) !== 1) {
			throw new \DomainException('must be HH:MM (24-hour)');
		}
		return trim($value);
	}

	private function optionalText(mixed $value, int $maxLength): ?string {
		if ($value === null) {
			return null;
		}
		if (!is_string($value)) {
			throw new \DomainException('must be a string');
		}
		$trimmed = trim($value);
		if ($trimmed === '') {
			return null;
		}
		if (mb_strlen($trimmed) > $maxLength) {
			throw new \DomainException('must be at most ' . $maxLength . ' characters');
		}
		return $trimmed;
	}

	private function optionalUrl(mixed $value): ?string {
		$url = $this->optionalText($value, self::MAX_URL_LENGTH);
		if ($url === null) {
			return null;
		}
		$scheme = parse_url($url, PHP_URL_SCHEME);
		$host = parse_url($url, PHP_URL_HOST);
		if (!in_array(strtolower((string)$scheme), ['http', 'https'], true) || !is_string($host) || $host === '') {
			throw new \DomainException('must be an http or https URL');
		}
		return $url;
	}

	/** @return list<int> */
	private function fileIds(mixed $value): array {
		if ($value === null) {
			return [];
		}
		if (!is_array($value) || !array_is_list($value)) {
			throw new \DomainException('must be a list of file ids');
		}
		$unique = [];
		/** @var mixed $entry */
		foreach ($value as $entry) {
			if (!is_int($entry) || $entry <= 0) {
				throw new \DomainException('must contain positive integer file ids');
			}
			$unique[$entry] = $entry;
		}
		$ids = array_values($unique);
		if (count($ids) > self::MAX_ATTACHMENTS) {
			throw new \DomainException('cannot attach more than ' . self::MAX_ATTACHMENTS . ' files');
		}
		return $ids;
	}

	private function position(mixed $value): int {
		if (!is_int($value) || $value < 0 || $value > self::MAX_POSITION) {
			throw new \DomainException('must be an integer between 0 and ' . self::MAX_POSITION);
		}
		return $value;
	}

	/**
	 * Checks `endDate` against `startDate`. Flights and ferries may arrive up to one calendar
	 * day before departure when crossing the International Date Line.
	 *
	 * @param array<string, mixed> $normalized
	 * @param array<string, string> $errors
	 */
	private function checkDateOrder(array $normalized, ?TripBooking $current, array &$errors): void {
		$start = array_key_exists('startDate', $normalized) ? $normalized['startDate'] : $current?->startDate;
		$end = array_key_exists('endDate', $normalized) ? $normalized['endDate'] : $current?->endDate;
		if (!is_string($start) || !is_string($end)) {
			return;
		}
		/** @var mixed $kind */
		$kind = array_key_exists('kind', $normalized) ? $normalized['kind'] : ($current->kind ?? 'other');
		$allowPreviousDay = is_string($kind) && in_array($kind, self::DATE_LINE_KINDS, true);

		$minEnd = $allowPreviousDay
			? (new \DateTimeImmutable($start . ' 00:00:00', new \DateTimeZone('UTC')))->modify('-1 day')->format('Y-m-d')
			: $start;

		if ($end >= $minEnd) {
			return;
		}

		$field = array_key_exists('endDate', $normalized)
			? 'endDate'
			: (array_key_exists('startDate', $normalized) ? 'startDate' : 'kind');
		$errors[$field] = $allowPreviousDay
			? 'must be at most one day before startDate for flight and ferry bookings'
			: 'must be on or after startDate';
	}
}
