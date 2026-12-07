<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Unit\Service;

use OCA\Tripbook\Exception\ValidationFailed;
use OCA\Tripbook\Service\GpxExporter;
use OCA\Tripbook\Service\GpxImporter;
use PHPUnit\Framework\TestCase;

final class GpxImporterTest extends TestCase {
	public function testParsesWaypointsFromExportedGpx(): void {
		$xml = GpxExporter::build(
			'Iceland',
			null,
			[
				['name' => 'Gullfoss', 'lat' => 64.3271, 'lon' => -20.1199, 'desc' => 'Waterfall viewpoint'],
				['name' => 'Vik', 'lat' => 63.4186, 'lon' => -19.0060, 'desc' => null],
			],
			['distanceM' => 0, 'segments' => [], 'legs' => []],
		);

		$waypoints = GpxImporter::parse($xml);

		$this->assertSame([
			['name' => 'Gullfoss', 'latitude' => 64.3271, 'longitude' => -20.1199, 'date' => null, 'note' => 'Waterfall viewpoint'],
			['name' => 'Vik', 'latitude' => 63.4186, 'longitude' => -19.006, 'date' => null, 'note' => null],
		], $waypoints);
	}

	public function testFallsBackToRoutePointsAndReadsDates(): void {
		$xml = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<gpx version="1.1" xmlns="http://www.topografix.com/GPX/1/1">
  <rte>
    <rtept lat="47.8095" lon="13.0550">
      <name>Salzburg</name>
      <cmt>Old town</cmt>
      <time>2026-09-01T09:30:00Z</time>
    </rtept>
    <rtept lat="47.2692" lon="11.4041">
      <name>Innsbruck</name>
      <time>2026-09-02T14:00:00Z</time>
    </rtept>
  </rte>
</gpx>
XML;

		$waypoints = GpxImporter::parse($xml);

		$this->assertSame([
			['name' => 'Salzburg', 'latitude' => 47.8095, 'longitude' => 13.055, 'date' => '2026-09-01', 'note' => 'Old town'],
			['name' => 'Innsbruck', 'latitude' => 47.2692, 'longitude' => 11.4041, 'date' => '2026-09-02', 'note' => null],
		], $waypoints);
	}

	public function testRejectsDoctypeAndInvalidDocuments(): void {
		$this->expectException(ValidationFailed::class);
		GpxImporter::parse('<!DOCTYPE gpx [<!ENTITY x "y">]><gpx><wpt lat="1" lon="2"/></gpx>');
	}

	public function testRejectsOutOfRangeCoordinates(): void {
		$this->expectException(ValidationFailed::class);
		GpxImporter::parse('<gpx version="1.1"><wpt lat="95.0" lon="10.0"><name>Bad</name></wpt></gpx>');
	}

	public function testRejectsGpxWithoutWaypoints(): void {
		$this->expectException(ValidationFailed::class);
		GpxImporter::parse('<gpx version="1.1"><metadata><name>Empty</name></metadata></gpx>');
	}
}
