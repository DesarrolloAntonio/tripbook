<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Unit\Service;

use OCA\Tripbook\Db\Place;
use OCA\Tripbook\Db\Stop;
use OCA\Tripbook\Service\GpxExporter;
use OCA\Tripbook\Service\StopPosition;
use PHPUnit\Framework\TestCase;

final class GpxExporterTest extends TestCase {
	public function testBuildsValidGpx11WithWaypointsAndRoadTrack(): void {
		$stop1 = new Stop();
		$stop1->id = 's1';
		$stop1->name = 'Salzburg & Old Town';
		$stop1->note = 'Morning coffee';
		$stop2 = new Stop();
		$stop2->id = 's2';
		$stop2->placeId = 'p2';
		$stop2->match = Stop::MATCH_CONFIRMED;
		$place2 = new Place();
		$place2->id = 'p2';
		$place2->name = 'Hallstatt';

		$positions = [
			new StopPosition('s1', 47.8095, 13.0550),
			new StopPosition('s2', 47.5622, 13.6493),
		];
		$waypoints = GpxExporter::waypoints($positions, [$stop1, $stop2], [$place2]);
		$route = [
			'distanceM' => 72_000,
			'segments' => [
				['kind' => 'road', 'coordinates' => [[13.0550, 47.8095], [13.35, 47.7], [13.6493, 47.5622]]],
			],
			'legs' => [],
		];

		$xml = GpxExporter::build('Alps Road Trip', 'Scenic drive', $waypoints, $route);
		$doc = simplexml_load_string($xml);

		$this->assertNotFalse($doc);
		$this->assertSame('1.1', (string)$doc['version']);
		$this->assertSame('Alps Road Trip', (string)$doc->metadata->name);
		$this->assertSame('Scenic drive', (string)$doc->metadata->desc);
		$this->assertCount(2, $doc->wpt);
		$this->assertSame('1. Salzburg & Old Town', (string)$doc->wpt[0]->name);
		$this->assertSame('47.809500', (string)$doc->wpt[0]['lat']);
		$this->assertSame('13.055000', (string)$doc->wpt[0]['lon']);
		$this->assertSame('Morning coffee', (string)$doc->wpt[0]->desc);
		$this->assertSame('2. Hallstatt', (string)$doc->wpt[1]->name);
		$this->assertCount(3, $doc->trk->trkseg->trkpt);
		$this->assertSame('47.562200', (string)$doc->trk->trkseg->trkpt[2]['lat']);
		$this->assertSame('13.649300', (string)$doc->trk->trkseg->trkpt[2]['lon']);
	}

	public function testSanitizesFilename(): void {
		$this->assertSame('alps-road-trip.gpx', GpxExporter::filename('Alps Road Trip!'));
		$this->assertSame('trip.gpx', GpxExporter::filename('   '));
	}
}
