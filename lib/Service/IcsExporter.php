<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

use OCA\Tripbook\Db\Place;
use OCA\Tripbook\Db\Stop;
use OCA\Tripbook\Db\Trip;
use OCA\Tripbook\Db\TripBooking;
use OCA\Tripbook\Db\TripPhoto;

/**
 * Exports a trip's date range, bookings (lodging, flights, trains, car rentals, activities…) and
 * dated stops as an RFC 5545 iCalendar (`.ics`) file ready for Nextcloud Calendar, Apple Calendar,
 * Google Calendar and Thunderbird.
 *
 * Times are exported as RFC 5545 floating local wall-clock times (matching Tripbook's booking
 * contract) so a flight departing at 09:30 always shows as 09:30 without timezone shifts.
 * Deterministic UIDs avoid duplicating events when re-importing the same trip (note that Nextcloud
 * Calendar leaves existing events untouched by default instead of overwriting them).
 */
final class IcsExporter {
	public const string CONTENT_TYPE = 'text/calendar';
	private const string CRLF = "\r\n";
	private const int MAX_OCTETS = 75;
	private const string PRODID = '-//Tripbook//Nextcloud//EN';

	/**
	 * Builds a complete RFC 5545 VCALENDAR string with CRLF line endings and 75-octet line folding.
	 *
	 * @param list<TripBooking> $bookings live bookings of the trip, in chronological order
	 * @param list<Stop> $stops live stops of the trip
	 * @param list<TripPhoto> $photos live photos of the trip
	 * @param list<Place> $places live places referenced by `$stops`
	 */
	public static function build(
		Trip $trip,
		array $bookings = [],
		array $stops = [],
		array $photos = [],
		array $places = [],
		?\DateTimeImmutable $now = null,
	): string {
		$dtstamp = ($now ?? new \DateTimeImmutable('now', new \DateTimeZone('UTC')))
			->setTimezone(new \DateTimeZone('UTC'))
			->format('Ymd\THis\Z');

		$lines = [
			'BEGIN:VCALENDAR',
			'VERSION:2.0',
			'PRODID:' . self::PRODID,
			'CALSCALE:GREGORIAN',
			'METHOD:PUBLISH',
			'X-WR-CALNAME:' . self::escapeText($trip->name),
		];

		$placesById = [];
		foreach ($places as $place) {
			$placesById[$place->id] = $place;
		}
		$earliestPhotoByStop = [];
		$photoDates = [];
		foreach ($photos as $photo) {
			if ($photo->hidden || $photo->takenAt === null) {
				continue;
			}
			$date = substr($photo->takenAt, 0, 10);
			if (self::isIsoDate($date)) {
				$photoDates[] = $date;
				if ($photo->stopId !== null && (!isset($earliestPhotoByStop[$photo->stopId]) || $date < $earliestPhotoByStop[$photo->stopId])) {
					$earliestPhotoByStop[$photo->stopId] = $date;
				}
			}
		}

		// 1. All-day transparent trip span event (if the trip has any start/end or dated entries).
		$range = self::tripDateRange($trip, $bookings, $stops, $photoDates);
		if ($range !== null) {
			[$startDate, $endDate] = $range;
			$lines[] = 'BEGIN:VEVENT';
			$lines[] = 'UID:trip-' . $trip->id . '@tripbook';
			$lines[] = 'DTSTAMP:' . $dtstamp;
			$lines[] = 'DTSTART;VALUE=DATE:' . self::compactDate($startDate);
			$lines[] = 'DTEND;VALUE=DATE:' . self::compactDate(self::addDays($endDate, 1));
			$lines[] = 'SUMMARY:' . self::escapeText($trip->name);
			if ($trip->notes !== null && trim($trip->notes) !== '') {
				$lines[] = 'DESCRIPTION:' . self::escapeText(trim($trip->notes));
			}
			$lines[] = 'TRANSP:TRANSPARENT';
			$lines[] = 'CATEGORIES:TRIP';
			$lines[] = 'END:VEVENT';
		}

		// 2. Bookings (lodging, flights, trains, car rentals, activities…).
		foreach ($bookings as $booking) {
			if ($booking->deleted) {
				continue;
			}
			$hasStart = $booking->startDate !== null && self::isIsoDate($booking->startDate);
			$hasEnd = $booking->endDate !== null && self::isIsoDate($booking->endDate);
			if (!$hasStart && !$hasEnd) {
				continue;
			}
			foreach (self::bookingEvent($booking, $dtstamp) as $line) {
				$lines[] = $line;
			}
		}

		// 3. Dated stops with a name or confirmed place (transparent all-day itinerary markers).
		$positions = StopPositions::of($photos, null, $stops, $places);
		$positionsByStop = [];
		foreach ($positions as $position) {
			$positionsByStop[$position->stopId] = $position;
		}
		foreach ($stops as $stop) {
			if ($stop->deleted) {
				continue;
			}
			$stopDate = $earliestPhotoByStop[$stop->id] ?? $stop->date;
			if ($stopDate === null || !self::isIsoDate($stopDate)) {
				continue;
			}
			$confirmedPlace = ($stop->match === Stop::MATCH_CONFIRMED && $stop->placeId !== null)
				? ($placesById[$stop->placeId] ?? null)
				: null;
			$label = self::nonEmpty($stop->name) ?? self::nonEmpty($confirmedPlace?->name);
			if ($label === null) {
				continue;
			}
			$pos = $positionsByStop[$stop->id] ?? null;
			$lat = $pos?->latitude ?? $stop->latitude ?? $confirmedPlace?->latitude;
			$lon = $pos?->longitude ?? $stop->longitude ?? $confirmedPlace?->longitude;

			$lines[] = 'BEGIN:VEVENT';
			$lines[] = 'UID:stop-' . $stop->id . '@tripbook';
			$lines[] = 'DTSTAMP:' . $dtstamp;
			$lines[] = 'DTSTART;VALUE=DATE:' . self::compactDate($stopDate);
			$lines[] = 'DTEND;VALUE=DATE:' . self::compactDate(self::addDays($stopDate, 1));
			$lines[] = 'SUMMARY:' . self::escapeText($label);
			if ($stop->note !== null && trim($stop->note) !== '') {
				$lines[] = 'DESCRIPTION:' . self::escapeText(trim($stop->note));
			}
			if ($lat !== null && $lon !== null) {
				$lines[] = 'GEO:' . number_format($lat, 6, '.', '') . ';' . number_format($lon, 6, '.', '');
			}
			$lines[] = 'TRANSP:TRANSPARENT';
			$lines[] = 'CATEGORIES:STOP';
			$lines[] = 'END:VEVENT';
		}

		$lines[] = 'END:VCALENDAR';

		return implode(self::CRLF, array_map(self::foldLine(...), $lines)) . self::CRLF;
	}

	/** Safe ASCII filename ending in `.ics`. */
	public static function filename(string $tripName): string {
		$slug = strtolower(trim((string)preg_replace('/[^a-zA-Z0-9]+/', '-', $tripName), '-'));
		return ($slug === '' ? 'trip' : substr($slug, 0, 80)) . '.ics';
	}

	/**
	 * @return list<string>
	 */
	private static function bookingEvent(TripBooking $booking, string $dtstamp): array {
		$startDate = ($booking->startDate !== null && self::isIsoDate($booking->startDate)) ? $booking->startDate : null;
		$endDate = ($booking->endDate !== null && self::isIsoDate($booking->endDate)) ? $booking->endDate : null;
		$startTime = self::validTime($booking->startTime);
		$endTime = self::validTime($booking->endTime);

		$timeNote = null;
		$lines = [
			'BEGIN:VEVENT',
			'UID:booking-' . $booking->id . '@tripbook',
			'DTSTAMP:' . $dtstamp,
		];

		if ($startDate !== null && $startTime !== null) {
			$startDt = self::localDateTime($startDate, $startTime);
			$lines[] = 'DTSTART:' . $startDt->format('Ymd\THis');
			if ($endDate !== null && $endTime !== null) {
				$candidate = self::localDateTime($endDate, $endTime);
				if ($candidate > $startDt) {
					$endDt = $candidate;
				} else {
					// International Date Line crossing (local arrival earlier than departure): keep valid
					// RFC 5545 DTEND > DTSTART and preserve the exact local arrival in DESCRIPTION.
					$endDt = $startDt->modify('+1 hour');
					$timeNote = 'Local arrival: ' . $endDate . ' ' . $endTime;
				}
			} elseif ($endTime !== null) {
				$candidate = self::localDateTime($startDate, $endTime);
				$endDt = $candidate > $startDt ? $candidate : $candidate->modify('+1 day');
			} elseif ($endDate !== null && $endDate > $startDate) {
				$endDt = self::localDateTime($endDate, $startTime);
			} else {
				$endDt = $startDt->modify('+1 hour');
			}
			$lines[] = 'DTEND:' . $endDt->format('Ymd\THis');
		} elseif ($startDate !== null) {
			$lines[] = 'DTSTART;VALUE=DATE:' . self::compactDate($startDate);
			if ($endDate !== null && $endDate > $startDate) {
				// For lodging, check-out date is already exclusive (nights are startDate..endDate-1).
				$exclusiveEnd = $booking->kind === 'lodging' ? $endDate : self::addDays($endDate, 1);
			} else {
				$exclusiveEnd = self::addDays($startDate, 1);
			}
			$lines[] = 'DTEND;VALUE=DATE:' . self::compactDate($exclusiveEnd);
			if ($endTime !== null) {
				$timeNote = 'Ends: ' . ($endDate !== null ? $endDate . ' ' : '') . $endTime;
			}
		} else {
			// End-date-only booking: export as an all-day event on that end date.
			$onlyEnd = (string)$endDate;
			$lines[] = 'DTSTART;VALUE=DATE:' . self::compactDate($onlyEnd);
			$lines[] = 'DTEND;VALUE=DATE:' . self::compactDate(self::addDays($onlyEnd, 1));
			if ($endTime !== null) {
				$timeNote = 'Ends: ' . $onlyEnd . ' ' . $endTime;
			}
		}

		$lines[] = 'SUMMARY:' . self::escapeText($booking->title);

		$location = self::bookingLocation($booking);
		if ($location !== null) {
			$lines[] = 'LOCATION:' . self::escapeText($location);
		}

		$descParts = [];
		$provider = self::nonEmpty($booking->provider);
		if ($provider !== null) {
			$descParts[] = 'Provider: ' . $provider;
		}
		$code = self::nonEmpty($booking->confirmationCode);
		if ($code !== null) {
			$descParts[] = 'Confirmation: ' . $code;
		}
		if ($timeNote !== null) {
			$descParts[] = $timeNote;
		}
		$notes = self::nonEmpty($booking->notes);
		if ($notes !== null) {
			$descParts[] = $notes;
		}
		if ($descParts !== []) {
			$lines[] = 'DESCRIPTION:' . self::escapeText(implode("\n", $descParts));
		}

		$url = self::safeUrl($booking->url);
		if ($url !== null) {
			$lines[] = 'URL:' . $url;
		}

		$lines[] = 'STATUS:CONFIRMED';
		$lines[] = 'CATEGORIES:' . strtoupper($booking->kind);
		$lines[] = 'END:VEVENT';
		return $lines;
	}

	/**
	 * @param list<TripBooking> $bookings
	 * @param list<Stop> $stops
	 * @param list<string> $photoDates
	 * @return array{string, string}|null
	 */
	private static function tripDateRange(Trip $trip, array $bookings, array $stops, array $photoDates): ?array {
		$dates = $photoDates;
		if ($trip->startDate !== null && self::isIsoDate($trip->startDate)) {
			$dates[] = $trip->startDate;
		}
		if ($trip->endDate !== null && self::isIsoDate($trip->endDate)) {
			$dates[] = $trip->endDate;
		}
		foreach ($bookings as $booking) {
			if ($booking->deleted) {
				continue;
			}
			$bStart = ($booking->startDate !== null && self::isIsoDate($booking->startDate)) ? $booking->startDate : null;
			$bEnd = ($booking->endDate !== null && self::isIsoDate($booking->endDate)) ? $booking->endDate : null;
			if ($bStart !== null) {
				$dates[] = $bStart;
			}
			// Never let an IDL booking's endDate earlier than its startDate pull the trip start backwards.
			if ($bEnd !== null && ($bStart === null || $bEnd >= $bStart)) {
				$dates[] = $bEnd;
			}
		}
		foreach ($stops as $stop) {
			if (!$stop->deleted && $stop->date !== null && self::isIsoDate($stop->date)) {
				$dates[] = $stop->date;
			}
		}
		if ($dates === []) {
			return null;
		}
		sort($dates);
		$start = ($trip->startDate !== null && self::isIsoDate($trip->startDate)) ? $trip->startDate : $dates[0];
		$end = ($trip->endDate !== null && self::isIsoDate($trip->endDate)) ? $trip->endDate : $dates[count($dates) - 1];
		if ($end < $start) {
			$end = $start;
		}
		return [$start, $end];
	}

	private static function bookingLocation(TripBooking $booking): ?string {
		$start = self::nonEmpty($booking->location);
		$end = self::nonEmpty($booking->endLocation);
		if ($start !== null && $end !== null) {
			return $start . ' -> ' . $end;
		}
		return $start ?? $end;
	}

	private static function nonEmpty(?string $value): ?string {
		if ($value === null) {
			return null;
		}
		$trimmed = trim($value);
		return $trimmed === '' ? null : $trimmed;
	}

	private static function isIsoDate(string $value): bool {
		$dt = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
		return $dt !== false && $dt->format('Y-m-d') === $value;
	}

	private static function validTime(?string $value): ?string {
		if ($value === null || preg_match('/^([01]\d|2[0-3]):[0-5]\d\z/', $value) !== 1) {
			return null;
		}
		return $value;
	}

	private static function compactDate(string $isoDate): string {
		return str_replace('-', '', $isoDate);
	}

	private static function addDays(string $isoDate, int $days): string {
		return (new \DateTimeImmutable($isoDate . 'T00:00:00Z'))->add(new \DateInterval('P' . $days . 'D'))->format('Y-m-d');
	}

	private static function localDateTime(string $isoDate, string $hhmm): \DateTimeImmutable {
		return new \DateTimeImmutable($isoDate . 'T' . $hhmm . ':00', new \DateTimeZone('UTC'));
	}

	private static function safeUrl(?string $value): ?string {
		if ($value === null) {
			return null;
		}
		$clean = trim(str_replace(["\r", "\n"], '', $value));
		return preg_match('#^https?://#i', $clean) === 1 ? $clean : null;
	}

	/** Escapes RFC 5545 TEXT values (`\`, `;`, `,`, newlines). */
	private static function escapeText(string $value): string {
		$normalized = str_replace(["\r\n", "\r"], "\n", $value);
		$escaped = str_replace(['\\', ';', ','], ['\\\\', '\;', '\,'], $normalized);
		return str_replace("\n", '\n', $escaped);
	}

	/**
	 * Folds a single content line at MAX_OCTETS (75 bytes) without splitting UTF-8 characters.
	 */
	private static function foldLine(string $line): string {
		if (strlen($line) <= self::MAX_OCTETS) {
			return $line;
		}
		$chars = preg_split('//u', $line, -1, PREG_SPLIT_NO_EMPTY);
		if ($chars === false) {
			return $line;
		}
		$out = '';
		$currentLen = 0;
		$limit = self::MAX_OCTETS;
		foreach ($chars as $char) {
			$charLen = strlen($char);
			if ($currentLen + $charLen > $limit && $currentLen > 0) {
				$out .= self::CRLF . ' ';
				$currentLen = 1;
			}
			$out .= $char;
			$currentLen += $charLen;
		}
		return $out;
	}
}
