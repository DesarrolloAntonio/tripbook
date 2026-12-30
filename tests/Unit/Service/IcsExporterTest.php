<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Unit\Service;

use OCA\Tripbook\Db\Place;
use OCA\Tripbook\Db\Stop;
use OCA\Tripbook\Db\Trip;
use OCA\Tripbook\Db\TripBooking;
use OCA\Tripbook\Service\IcsExporter;
use PHPUnit\Framework\TestCase;

final class IcsExporterTest extends TestCase {
	private const string NOW = '2026-08-01T12:00:00Z';

	private static function trip(string $name = 'Alps Road Trip', ?string $start = '2026-08-12', ?string $end = '2026-08-15', ?string $notes = null): Trip {
		$trip = new Trip();
		$trip->id = '019b0000-0000-7000-8000-000000000001';
		$trip->userId = 'ana';
		$trip->name = $name;
		$trip->startDate = $start;
		$trip->endDate = $end;
		$trip->notes = $notes;
		$trip->deleted = false;
		return $trip;
	}

	private static function booking(string $id, string $kind, string $title): TripBooking {
		$booking = new TripBooking();
		$booking->id = $id;
		$booking->userId = 'ana';
		$booking->tripId = '019b0000-0000-7000-8000-000000000001';
		$booking->kind = $kind;
		$booking->title = $title;
		$booking->deleted = false;
		return $booking;
	}

	private static function unfold(string $ics): string {
		return str_replace("\r\n ", '', $ics);
	}

	public function testExportsTripSpanBookingsAndDatedStopsAsValidRfc5545(): void {
		$trip = self::trip('Alps; Summer, 2026', '2026-08-12', '2026-08-15', "Bring jackets\nCheck tolls");

		$flight = self::booking('b-flight', 'flight', 'IB3162 Madrid -> Munich');
		$flight->startDate = '2026-08-12';
		$flight->startTime = '09:30';
		$flight->endDate = '2026-08-12';
		$flight->endTime = '12:05';
		$flight->location = 'Madrid (MAD)';
		$flight->endLocation = 'Munich (MUC)';
		$flight->provider = 'Iberia';
		$flight->confirmationCode = 'XYZ789';
		$flight->url = 'https://iberia.example/booking/XYZ789';
		$flight->notes = 'Terminal 4; Seat 12A, window';

		$hotel = self::booking('b-hotel', 'lodging', 'Hotel Edelweiss');
		$hotel->startDate = '2026-08-12';
		$hotel->endDate = '2026-08-15';
		$hotel->location = 'Zermatt';

		$undated = self::booking('b-undated', 'other', 'Flexible museum');
		$undated->startDate = null;

		$place = new Place();
		$place->id = 'p-1';
		$place->userId = 'ana';
		$place->name = 'Neuschwanstein Castle';
		$place->latitude = 47.5576;
		$place->longitude = 10.7498;
		$place->deleted = false;

		$stop = new Stop();
		$stop->id = 's-1';
		$stop->userId = 'ana';
		$stop->tripId = $trip->id;
		$stop->name = null;
		$stop->placeId = 'p-1';
		$stop->match = Stop::MATCH_CONFIRMED;
		$stop->date = '2026-08-13';
		$stop->note = 'Morning tickets';
		$stop->deleted = false;

		$ics = IcsExporter::build($trip, [$flight, $hotel, $undated], [$stop], [], [$place], new \DateTimeImmutable(self::NOW));

		// Strictly CRLF endings and every physical line <= 75 octets.
		$this->assertStringEndsWith("\r\n", $ics);
		$withoutCrlf = str_replace("\r\n", '', $ics);
		$this->assertStringNotContainsString("\n", $withoutCrlf);
		$this->assertStringNotContainsString("\r", $withoutCrlf);
		foreach (explode("\r\n", rtrim($ics, "\r\n")) as $rawLine) {
			$this->assertLessThanOrEqual(75, strlen($rawLine), 'Line exceeded 75 octets: ' . $rawLine);
		}

		$unfolded = self::unfold($ics);
		$this->assertStringContainsString("BEGIN:VCALENDAR\r\n", $unfolded);
		$this->assertStringContainsString("X-WR-CALNAME:Alps\\; Summer\\, 2026\r\n", $unfolded);

		// Trip span event (exclusive DTEND = 2026-08-16).
		$this->assertStringContainsString("UID:trip-019b0000-0000-7000-8000-000000000001@tripbook\r\n", $unfolded);
		$this->assertStringContainsString("DTSTART;VALUE=DATE:20260812\r\n", $unfolded);
		$this->assertStringContainsString("DTEND;VALUE=DATE:20260816\r\n", $unfolded);
		$this->assertStringContainsString("DESCRIPTION:Bring jackets\\nCheck tolls\r\n", $unfolded);

		// Flight timed event (floating local times, escaped text, URL, location).
		$this->assertStringContainsString("UID:booking-b-flight@tripbook\r\n", $unfolded);
		$this->assertStringContainsString("DTSTART:20260812T093000\r\n", $unfolded);
		$this->assertStringContainsString("DTEND:20260812T120500\r\n", $unfolded);
		$this->assertStringContainsString("LOCATION:Madrid (MAD) -> Munich (MUC)\r\n", $unfolded);
		$this->assertStringContainsString("DESCRIPTION:Provider: Iberia\\nConfirmation: XYZ789\\nTerminal 4\\; Seat 12A\\, window\r\n", $unfolded);
		$this->assertStringContainsString("URL:https://iberia.example/booking/XYZ789\r\n", $unfolded);
		$this->assertStringContainsString("CATEGORIES:FLIGHT\r\n", $unfolded);

		// Lodging check-out date is exclusive (20260815, not +1 day).
		$this->assertStringContainsString("UID:booking-b-hotel@tripbook\r\n", $unfolded);
		$this->assertStringContainsString("DTSTART;VALUE=DATE:20260812\r\nDTEND;VALUE=DATE:20260815\r\n", $unfolded);

		// Undated booking omitted.
		$this->assertStringNotContainsString('b-undated', $unfolded);

		// Dated stop uses confirmed place name & GEO coordinates.
		$this->assertStringContainsString("UID:stop-s-1@tripbook\r\n", $unfolded);
		$this->assertStringContainsString("SUMMARY:Neuschwanstein Castle\r\n", $unfolded);
		$this->assertStringContainsString("GEO:47.557600;10.749800\r\n", $unfolded);
		$this->assertStringContainsString("CATEGORIES:STOP\r\n", $unfolded);
	}

	public function testHandlesInternationalDateLineOvernightTimesAndUtf8Folding(): void {
		$trip = self::trip('Tokyo -> San Francisco', '2026-09-10', '2026-09-10');

		// Crosses International Date Line (arrives previous calendar day local time).
		$idlFlight = self::booking('b-idl', 'flight', 'NH8 Tokyo -> San Francisco');
		$idlFlight->startDate = '2026-09-10';
		$idlFlight->startTime = '17:00';
		$idlFlight->endDate = '2026-09-09';
		$idlFlight->endTime = '10:30';

		// Overnight train with no explicit endDate.
		$train = self::booking('b-train', 'train', 'Nightjet Sleeper');
		$train->startDate = '2026-09-10';
		$train->startTime = '22:45';
		$train->endTime = '06:15';
		$train->notes = str_repeat('Ávila → Múnich ', 10);

		$ics = IcsExporter::build($trip, [$idlFlight, $train], [], [], [], new \DateTimeImmutable(self::NOW));
		foreach (explode("\r\n", rtrim($ics, "\r\n")) as $rawLine) {
			$this->assertLessThanOrEqual(75, strlen($rawLine));
			$this->assertTrue(mb_check_encoding($rawLine, 'UTF-8'), 'Line folding split a multi-byte UTF-8 character');
		}

		$unfolded = self::unfold($ics);
		// IDL flight clamps DTEND to +1h and keeps local arrival in DESCRIPTION.
		$this->assertStringContainsString("DTSTART:20260910T170000\r\nDTEND:20260910T180000\r\n", $unfolded);
		$this->assertStringContainsString('Local arrival: 2026-09-09 10:30', $unfolded);
		// Overnight train rolls over DTEND to 2026-09-11 06:15.
		$this->assertStringContainsString("DTSTART:20260910T224500\r\nDTEND:20260911T061500\r\n", $unfolded);
	}

	public function testFilenameSanitizesTripName(): void {
		$this->assertSame('alps-road-trip-2026.ics', IcsExporter::filename('Alps Road Trip (2026)!'));
		$this->assertSame('trip.ics', IcsExporter::filename('   !!!   '));
	}

	public function testPreservesEndTimeInDescriptionWhenStartTimeIsMissing(): void {
		$trip = self::trip('Vienna', '2026-08-12', '2026-08-15');
		$hotel = self::booking('b-checkout', 'lodging', 'Hotel Sacher');
		$hotel->startDate = '2026-08-12';
		$hotel->startTime = null;
		$hotel->endDate = '2026-08-15';
		$hotel->endTime = '11:00';
		$hotel->notes = 'Late check-out confirmed';

		$unfolded = self::unfold(IcsExporter::build($trip, [$hotel], [], [], [], new \DateTimeImmutable(self::NOW)));
		$this->assertStringContainsString("DTSTART;VALUE=DATE:20260812\r\nDTEND;VALUE=DATE:20260815\r\n", $unfolded);
		$this->assertStringContainsString("DESCRIPTION:Ends: 2026-08-15 11:00\\nLate check-out confirmed\r\n", $unfolded);
	}

	public function testExportsBookingWithOnlyEndDateAsAllDayEvent(): void {
		$trip = self::trip('Road Trip', null, null);
		$dropoff = self::booking('b-end-only', 'car', 'Return rental car');
		$dropoff->startDate = null;
		$dropoff->startTime = null;
		$dropoff->endDate = '2026-08-14';
		$dropoff->endTime = '18:30';

		$unfolded = self::unfold(IcsExporter::build($trip, [$dropoff], [], [], [], new \DateTimeImmutable(self::NOW)));
		$this->assertStringContainsString("UID:booking-b-end-only@tripbook\r\n", $unfolded);
		$this->assertStringContainsString("DTSTART;VALUE=DATE:20260814\r\nDTEND;VALUE=DATE:20260815\r\n", $unfolded);
		$this->assertStringContainsString("DESCRIPTION:Ends: 2026-08-14 18:30\r\n", $unfolded);
	}

	public function testUndatedTripWithInternationalDateLineFlightDoesNotStartEarly(): void {
		$trip = self::trip('Tokyo -> Honolulu', null, null);
		$idlFlight = self::booking('b-idl-only', 'flight', 'JL784 Tokyo -> Honolulu');
		$idlFlight->startDate = '2026-09-10';
		$idlFlight->startTime = '21:30';
		$idlFlight->endDate = '2026-09-09';
		$idlFlight->endTime = '10:15';

		$unfolded = self::unfold(IcsExporter::build($trip, [$idlFlight], [], [], [], new \DateTimeImmutable(self::NOW)));
		$this->assertStringContainsString(
			"UID:trip-019b0000-0000-7000-8000-000000000001@tripbook\r\nDTSTAMP:20260801T120000Z\r\nDTSTART;VALUE=DATE:20260910\r\nDTEND;VALUE=DATE:20260911\r\n",
			$unfolded,
		);
	}
}
