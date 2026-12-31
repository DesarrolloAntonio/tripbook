<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Unit\Service;

use OCA\Tripbook\Exception\ValidationFailed;
use OCA\Tripbook\Service\PlaceImportParser;
use PHPUnit\Framework\TestCase;

final class PlaceImportParserTest extends TestCase {
	public function testParsesGoogleTakeoutAndGenericGeoJson(): void {
		$json = json_encode([
			'type' => 'FeatureCollection',
			'features' => [
				[
					'type' => 'Feature',
					'geometry' => ['type' => 'Point', 'coordinates' => [-3.692127, 40.413782]],
					'properties' => [
						'google_maps_url' => 'https://www.google.com/maps/place/Museo+del+Prado',
						'location' => [
							'name' => 'Museo Nacional del Prado',
							'address' => 'C. de Ruiz de Alarcón, 23, Madrid',
						],
						'Comment' => 'Book tickets ahead',
					],
				],
				[
					'type' => 'Feature',
					'geometry' => ['type' => 'Point', 'coordinates' => [0, 0]],
					'properties' => [
						'Title' => 'Null Island Buoy',
						'tags' => ['wishlist', 'art', 'Wishlist'],
						'rating' => 5,
						'status' => 'visited',
						'category' => 'place',
					],
				],
				[
					'type' => 'Feature',
					'geometry' => ['type' => 'Polygon', 'coordinates' => [[[-3.68, 40.41], [-3.68, 40.42], [-3.69, 40.42], [-3.69, 40.41]]]],
					'properties' => [
						'name' => 'Retiro Park',
					],
				],
				[
					'type' => 'Feature',
					'geometry' => ['type' => 'Point', 'coordinates' => [10.0, 20.0]],
					'properties' => [],
				],
			],
		], JSON_THROW_ON_ERROR);

		$result = PlaceImportParser::parse($json, 'Saved Places.json');
		$this->assertSame('geojson', $result['format']);
		$this->assertSame(1, $result['skippedInvalid']);
		$this->assertCount(3, $result['places']);

		$first = $result['places'][0];
		$this->assertSame('Museo Nacional del Prado', $first['name']);
		$this->assertSame(40.413782, $first['latitude']);
		$this->assertSame(-3.692127, $first['longitude']);
		$this->assertSame('C. de Ruiz de Alarcón, 23, Madrid', $first['locationText']);
		$this->assertSame('Book tickets ahead', $first['description']);
		$this->assertSame('https://www.google.com/maps/place/Museo+del+Prado', $first['link']);

		$second = $result['places'][1];
		$this->assertSame(0.0, $second['latitude'], 'Generic GeoJSON preserves (0, 0) coordinates');
		$this->assertSame(0.0, $second['longitude']);
		$this->assertSame(['wishlist', 'art'], $second['tags']);
		$this->assertSame(5, $second['rating']);
		$this->assertSame('visited', $second['status']);
		$this->assertSame('place', $second['category']);

		$third = $result['places'][2];
		$this->assertSame('Retiro Park', $third['name']);
		$this->assertSame(40.415, $third['latitude']);
		$this->assertSame(-3.685, $third['longitude']);
	}

	public function testParsesKmlPlacemarksAndStripsHtmlAndRejectsXxe(): void {
		$kml = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<kml xmlns="http://www.opengis.net/kml/2.2">
  <Document>
    <Placemark>
      <name>Alhambra</name>
      <address>Calle Real de la Alhambra, Granada</address>
      <description><![CDATA[<p>Nasrid Palaces<br/>Book early</p>]]></description>
      <ExtendedData>
        <Data name="url"><value>https://www.alhambra-patronato.es</value></Data>
        <Data name="tags"><value>unesco, history</value></Data>
      </ExtendedData>
      <Point><coordinates>-3.5881,37.1761,730</coordinates></Point>
    </Placemark>
    <Placemark>
      <name>Mezquita</name>
      <ExtendedData>
        <SchemaData schemaUrl="#PlacesSchema">
          <SimpleData name="address">C. Cardenal Herrero, 1, Córdoba</SimpleData>
          <SimpleData name="url">https://mezquita-catedraldecordoba.es</SimpleData>
          <SimpleData name="tags">architecture;andalusia</SimpleData>
        </SchemaData>
      </ExtendedData>
      <Point><coordinates>-4.7794,37.8789,0</coordinates></Point>
    </Placemark>
  </Document>
</kml>
XML;

		$result = PlaceImportParser::parse($kml, 'spain.kml');
		$this->assertSame('kml', $result['format']);
		$this->assertCount(2, $result['places']);
		$p = $result['places'][0];
		$this->assertSame('Alhambra', $p['name']);
		$this->assertSame(37.1761, $p['latitude']);
		$this->assertSame(-3.5881, $p['longitude']);
		$this->assertSame("Nasrid Palaces\nBook early", $p['description']);
		$this->assertSame('https://www.alhambra-patronato.es', $p['link']);
		$this->assertSame(['unesco', 'history'], $p['tags']);

		$p2 = $result['places'][1];
		$this->assertSame('Mezquita', $p2['name']);
		$this->assertSame('C. Cardenal Herrero, 1, Córdoba', $p2['locationText']);
		$this->assertSame('https://mezquita-catedraldecordoba.es', $p2['link']);
		$this->assertSame(['architecture', 'andalusia'], $p2['tags']);

		$xxe = '<?xml version="1.0"?><!DOCTYPE kml [<!ENTITY x SYSTEM "file:///etc/passwd">]><kml/>';
		$this->expectException(ValidationFailed::class);
		PlaceImportParser::parse($xxe, 'bad.kml');
	}

	public function testParsesGpxWaypoints(): void {
		$gpx = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<gpx version="1.1" xmlns="http://www.topografix.com/GPX/1/1">
  <wpt lat="46.5472" lon="7.9821">
    <name>Lauterbrunnen</name>
    <desc>Valley of 72 waterfalls</desc>
    <link href="https://lauterbrunnen.example"/>
  </wpt>
</gpx>
XML;

		$result = PlaceImportParser::parse($gpx, 'alps.gpx');
		$this->assertSame('gpx', $result['format']);
		$this->assertCount(1, $result['places']);
		$this->assertSame('Lauterbrunnen', $result['places'][0]['name']);
		$this->assertSame(46.5472, $result['places'][0]['latitude']);
		$this->assertSame(7.9821, $result['places'][0]['longitude']);
		$this->assertSame('Valley of 72 waterfalls', $result['places'][0]['description']);
		$this->assertSame('https://lauterbrunnen.example', $result['places'][0]['link']);
	}

	public function testParsesGoogleTakeoutCsvWithBomAndSemicolonSpanishCsv(): void {
		$takeoutCsv = "\xEF\xBB\xBFTitle,Note,URL,Tags,Comment\n"
			. "\"Café Central\",\"Try strudel\",\"https://www.google.com/maps/place/Cafe+Central/@48.2104,16.3654,17z\",\"coffee;vienna\",\"\"\n"
			. "\"No Coords Bakery\",\"\",\"https://bakery.example\",\"food\",\"Best croissants\"\n";

		$res1 = PlaceImportParser::parse($takeoutCsv, 'Favorites.csv');
		$this->assertSame('csv', $res1['format']);
		$this->assertCount(2, $res1['places']);
		$this->assertSame('Café Central', $res1['places'][0]['name']);
		$this->assertSame(48.2104, $res1['places'][0]['latitude']);
		$this->assertSame(16.3654, $res1['places'][0]['longitude']);
		$this->assertSame(['coffee', 'vienna'], $res1['places'][0]['tags']);
		$this->assertSame('Try strudel', $res1['places'][0]['description']);

		$this->assertSame('No Coords Bakery', $res1['places'][1]['name']);
		$this->assertNull($res1['places'][1]['latitude']);
		$this->assertSame('Best croissants', $res1['places'][1]['description']);

		$esCsv = "Nombre;Latitud;Longitud;Etiquetas;Estado;Valoración\n"
			. "Mirador de San Nicolás;37.1811;-3.5927;vistas,atardecer;visited;5\n";
		$res2 = PlaceImportParser::parse($esCsv, 'lugares.csv');
		$this->assertSame('csv', $res2['format']);
		$this->assertCount(1, $res2['places']);
		$this->assertSame('Mirador de San Nicolás', $res2['places'][0]['name']);
		$this->assertSame('visited', $res2['places'][0]['status']);
		$this->assertSame(5, $res2['places'][0]['rating']);
		$this->assertSame(['vistas', 'atardecer'], $res2['places'][0]['tags']);
	}

	public function testRejectsEmptyOrUnrecognizedInput(): void {
		try {
			PlaceImportParser::parse('   ');
			$this->fail('Expected ValidationFailed');
		} catch (ValidationFailed) {
			$this->addToAssertionCount(1);
		}

		$this->expectException(ValidationFailed::class);
		PlaceImportParser::parse("foo,bar\n1,2\n", 'random.csv');
	}

	public function testParsesRealisticGoogleTakeoutJsonAndCsvFixtures(): void {
		$jsonFixture = file_get_contents(__DIR__ . '/../../fixtures/import/google-takeout-saved-places.json');
		$this->assertIsString($jsonFixture);
		$jsonResult = PlaceImportParser::parse($jsonFixture, 'Saved Places.json');
		$this->assertSame('geojson', $jsonResult['format']);
		$this->assertCount(3, $jsonResult['places']);

		$this->assertSame('Museo Nacional del Prado', $jsonResult['places'][0]['name']);
		$this->assertSame(40.4137818, $jsonResult['places'][0]['latitude']);
		$this->assertSame('Free entry last two hours', $jsonResult['places'][0]['description']);

		// Takeout [0, 0] placeholder becomes null.
		$this->assertSame('Café Novelty', $jsonResult['places'][1]['name']);
		$this->assertNull($jsonResult['places'][1]['latitude']);
		$this->assertNull($jsonResult['places'][1]['longitude']);
		$this->assertSame('Plaza Mayor, Salamanca, Spain', $jsonResult['places'][1]['locationText']);

		// Legacy Takeout structure.
		$this->assertSame('Festung Hohensalzburg', $jsonResult['places'][2]['name']);
		$this->assertSame(47.795, $jsonResult['places'][2]['latitude']);
		$this->assertSame(13.0455, $jsonResult['places'][2]['longitude']);

		$csvFixture = file_get_contents(__DIR__ . '/../../fixtures/import/google-takeout-list.csv');
		$this->assertIsString($csvFixture);
		$csvResult = PlaceImportParser::parse($csvFixture, 'Want to go.csv');
		$this->assertSame('csv', $csvResult['format']);
		$this->assertCount(2, $csvResult['places']);
		$this->assertSame('Mirador de San Nicolás', $csvResult['places'][0]['name']);
		$this->assertSame(37.1811, $csvResult['places'][0]['latitude']);
		$this->assertSame(-3.5927, $csvResult['places'][0]['longitude']);
		$this->assertSame('Sunset view, bring jacket', $csvResult['places'][0]['description']);
		$this->assertSame(['views', 'granada'], $csvResult['places'][0]['tags']);

		$this->assertSame('Mercado de San Miguel', $csvResult['places'][1]['name']);
		$this->assertNull($csvResult['places'][1]['latitude']);
		$this->assertSame("Tapas, vermouth, oysters\nBusy at noon", $csvResult['places'][1]['description']);
	}

	public function testCsvDelimiterDetectionIgnoresCommasInsideQuotedHeaders(): void {
		// Multiple commas inside a quoted column header must not override the unquoted ';' delimiter.
		$csv = "Name;\"Notes, tips, details, more\";Lat;Lon\n"
			. "\"Plaza, Mayor\";\"Good coffee, cheap\";40.4155;-3.7074\n";

		$result = PlaceImportParser::parse($csv, 'quoted.csv');
		$this->assertSame('csv', $result['format']);
		$this->assertCount(1, $result['places']);
		$this->assertSame('Plaza, Mayor', $result['places'][0]['name']);
		$this->assertSame(40.4155, $result['places'][0]['latitude']);
		$this->assertSame(-3.7074, $result['places'][0]['longitude']);
	}

	/** @param array<string, string> $entries */
	private static function makeZip(array $entries): string {
		$tmp = tempnam(sys_get_temp_dir(), 'tripbook-zip-test-');
		self::assertIsString($tmp);
		$zip = new \ZipArchive();
		self::assertTrue($zip->open($tmp, \ZipArchive::CREATE | \ZipArchive::OVERWRITE));
		foreach ($entries as $name => $content) {
			$zip->addFromString($name, $content);
		}
		$zip->close();
		$bytes = (string)file_get_contents($tmp);
		@unlink($tmp);
		return $bytes;
	}

	public function testParsesGoogleTakeoutZipMergingJsonCoordinatesWithCsvListsAndNotes(): void {
		$savedPlacesJson = (string)file_get_contents(__DIR__ . '/../../fixtures/import/google-takeout-saved-places.json');
		$wantToGoCsv = "Title,Note,URL,Tags,Comment\n"
			// Same place as Saved Places.json (by folded name, no coords in CSV) -> must merge, not duplicate!
			. "\"Museo Nacional del Prado\",\"Go on Sunday evening\",\"https://www.google.com/maps/place/Prado\",\"art\",\"\"\n"
			// Same place as Festung Hohensalzburg by Google Maps CID even with slightly different title -> must merge!
			. "\"Hohensalzburg Fortress\",\"Take the funicular\",\"http://maps.google.com/?cid=112233445566778899\",\"castle\",\"\"\n"
			// CSV-only place -> added with list name tag and planned status.
			. "\"Casa Lucio\",\"Huevos rotos\",\"https://casalucio.example\",\"tapas\",\"\"\n";
		$madridCsv = "Title,Note,URL,Tags,Comment\n"
			. "\"Museo Nacional del Prado\",\"\",\"https://www.google.com/maps/place/Prado\",\"\",\"Must see Velázquez\"\n";

		$zipBytes = self::makeZip([
			'Takeout/archive_browser.html' => '<html>ignored</html>',
			'Takeout/Maps (your places)/Saved Places.json' => $savedPlacesJson,
			'Takeout/Saved/Want to go.csv' => $wantToGoCsv,
			'Takeout/Saved/Restaurantes Madrid.csv' => $madridCsv,
			'__MACOSX/Takeout/._Saved Places.json' => 'garbage',
		]);

		$result = PlaceImportParser::parseArchive($zipBytes, 'takeout-20261231.zip');
		$this->assertSame('takeout', $result['format']);
		// 3 from JSON + 1 CSV-only = 4 unique places (zero duplicates!).
		$this->assertCount(4, $result['places']);

		$prado = $result['places'][0];
		$this->assertSame('Museo Nacional del Prado', $prado['name']);
		$this->assertSame(40.4137818, $prado['latitude']);
		$this->assertSame(-3.6921271, $prado['longitude']);
		$this->assertSame('C. de Ruiz de Alarcón, 23, Retiro, 28014 Madrid, Spain', $prado['locationText']);
		$this->assertSame("Free entry last two hours\nGo on Sunday evening\nMust see Velázquez", $prado['description']);
		$this->assertSame('planned', $prado['status']);
		$this->assertSame(['art', 'Want to go', 'Restaurantes Madrid'], $prado['tags']);

		$festung = $result['places'][2];
		$this->assertSame('Festung Hohensalzburg', $festung['name']);
		$this->assertSame(47.795, $festung['latitude']);
		$this->assertSame('Take the funicular', $festung['description']);
		$this->assertSame(['castle', 'Want to go'], $festung['tags']);

		$lucio = $result['places'][3];
		$this->assertSame('Casa Lucio', $lucio['name']);
		$this->assertSame('Huevos rotos', $lucio['description']);
		$this->assertSame('planned', $lucio['status']);
		$this->assertSame(['tapas', 'Want to go'], $lucio['tags']);
	}

	public function testParsesKmzArchiveAndRejectsInvalidOrEmptyZip(): void {
		$kml = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<kml xmlns="http://www.opengis.net/kml/2.2">
  <Document>
    <Placemark>
      <name>Sagrada Família</name>
      <Point><coordinates>2.1744,41.4036,0</coordinates></Point>
    </Placemark>
  </Document>
</kml>
XML;
		$kmzBytes = self::makeZip(['doc.kml' => $kml]);
		$result = PlaceImportParser::parseArchive($kmzBytes, 'barcelona.kmz');
		$this->assertSame('kmz', $result['format']);
		$this->assertCount(1, $result['places']);
		$this->assertSame('Sagrada Família', $result['places'][0]['name']);
		$this->assertSame(41.4036, $result['places'][0]['latitude']);

		try {
			PlaceImportParser::parseArchive('not-a-zip', 'broken.zip');
			$this->fail('Expected ValidationFailed');
		} catch (ValidationFailed) {
			$this->addToAssertionCount(1);
		}

		$emptyZip = self::makeZip(['readme.txt' => 'no places here']);
		$this->expectException(ValidationFailed::class);
		PlaceImportParser::parseArchive($emptyZip, 'empty.zip');
	}

	public function testDoesNotAutoMergeAmbiguousSameNameEntriesWithoutCoordinates(): void {
		$json = json_encode([
			'type' => 'FeatureCollection',
			'features' => [
				[
					'type' => 'Feature',
					'geometry' => ['type' => 'Point', 'coordinates' => [-3.7038, 40.4168]],
					'properties' => [
						'google_maps_url' => 'http://maps.google.com/?cid=1001',
						'location' => ['name' => 'Starbucks', 'address' => 'Madrid'],
					],
				],
				[
					'type' => 'Feature',
					'geometry' => ['type' => 'Point', 'coordinates' => [-0.1276, 51.5072]],
					'properties' => [
						'google_maps_url' => 'http://maps.google.com/?cid=1002',
						'location' => ['name' => 'Starbucks', 'address' => 'London'],
					],
				],
				[
					'type' => 'Feature',
					'geometry' => ['type' => 'Point', 'coordinates' => [2.1744, 41.4036]],
					'properties' => [
						'google_maps_url' => 'http://maps.google.com/?cid=2001',
						'location' => ['name' => 'Unique Cafe', 'address' => 'Barcelona'],
					],
				],
			],
		], JSON_THROW_ON_ERROR);

		$csv = "Title,Note,URL,Tags,Comment\n"
			// Ambiguous: two Starbucks exist in Saved Places.json -> must NOT merge into either!
			. "\"Starbucks\",\"Try pumpkin spice\",\"https://www.google.com/maps/place/Starbucks\",\"coffee\",\"\"\n"
			// Unique name match -> MUST merge cleanly!
			. "\"Unique Cafe\",\"Great matcha\",\"https://www.google.com/maps/place/Unique+Cafe\",\"tea\",\"\"\n";

		$zipBytes = self::makeZip([
			'Takeout/Maps (your places)/Saved Places.json' => $json,
			'Takeout/Saved/Want to go.csv' => $csv,
		]);

		$result = PlaceImportParser::parseArchive($zipBytes, 'ambiguous.zip');
		// 2 original Starbucks + 1 merged Unique Cafe + 1 unmerged CSV Starbucks = 4 entries.
		$this->assertCount(4, $result['places']);

		$this->assertSame('Madrid', $result['places'][0]['locationText']);
		$this->assertNull($result['places'][0]['description'], 'Madrid Starbucks must not receive ambiguous CSV note');
		$this->assertSame([], $result['places'][0]['tags']);

		$this->assertSame('London', $result['places'][1]['locationText']);
		$this->assertNull($result['places'][1]['description'], 'London Starbucks must not receive ambiguous CSV note');
		$this->assertSame([], $result['places'][1]['tags']);

		$this->assertSame('Unique Cafe', $result['places'][2]['name']);
		$this->assertSame(41.4036, $result['places'][2]['latitude']);
		$this->assertSame('Great matcha', $result['places'][2]['description']);
		$this->assertSame(['tea', 'Want to go'], $result['places'][2]['tags']);

		$this->assertSame('Starbucks', $result['places'][3]['name']);
		$this->assertNull($result['places'][3]['latitude']);
		$this->assertSame('Try pumpkin spice', $result['places'][3]['description']);
		$this->assertSame(['coffee', 'Want to go'], $result['places'][3]['tags']);
	}

	public function testRejectsZipExceedingEntryLimitExplicitly(): void {
		$entries = [];
		for ($i = 0; $i <= PlaceImportParser::MAX_ARCHIVE_ENTRIES; $i++) {
			$entries['dir/file-' . $i . '.txt'] = 'x';
		}
		$zipBytes = self::makeZip($entries);

		try {
			PlaceImportParser::parseArchive($zipBytes, 'too-many.zip');
			$this->fail('Expected ValidationFailed when archive exceeds MAX_ARCHIVE_ENTRIES');
		} catch (ValidationFailed $e) {
			$this->assertStringContainsString('too many entries', $e->errors['content'] ?? '');
		}
	}

	public function testRejectsOversizedPrimaryPlaceFileInZipWhileIgnoringOversizedLocationHistory(): void {
		$oversizedContent = str_repeat('a', PlaceImportParser::MAX_BYTES + 1024);

		// 1. Primary place file (Saved Places.json) > 5 MB must fail explicitly instead of silently skipping.
		$oversizedPrimaryZip = self::makeZip([
			'Takeout/Maps (your places)/Saved Places.json' => $oversizedContent,
			'Takeout/Saved/Want to go.csv' => "Title,Note,URL,Tags,Comment\n\"Fallback\",\"\",\"https://example.org\",\"\",\"\"\n",
		]);
		try {
			PlaceImportParser::parseArchive($oversizedPrimaryZip, 'huge-saved-places.zip');
			$this->fail('Expected ValidationFailed for oversized Saved Places.json');
		} catch (ValidationFailed $e) {
			$this->assertStringContainsString('Saved Places.json', $e->errors['content'] ?? '');
			$this->assertStringContainsString('5 MB', $e->errors['content'] ?? '');
		}

		// 2. Irrelevant Location History Records.json > 5 MB is ignored cleanly and Saved Places.json still imports.
		$savedPlacesJson = (string)file_get_contents(__DIR__ . '/../../fixtures/import/google-takeout-saved-places.json');
		$withHistoryZip = self::makeZip([
			'Takeout/Location History/Records.json' => $oversizedContent,
			'Takeout/Maps (your places)/Saved Places.json' => $savedPlacesJson,
		]);
		$result = PlaceImportParser::parseArchive($withHistoryZip, 'takeout-with-history.zip');
		$this->assertSame('takeout', $result['format']);
		$this->assertCount(3, $result['places']);
	}

	public function testDoesNotAutoMergeSameNameSplitAcrossDifferentCsvLists(): void {
		$json = json_encode([
			'type' => 'FeatureCollection',
			'features' => [
				[
					'type' => 'Feature',
					'geometry' => ['type' => 'Point', 'coordinates' => [-3.7038, 40.4168]],
					'properties' => [
						'google_maps_url' => 'http://maps.google.com/?cid=5001',
						'location' => ['name' => 'Starbucks', 'address' => 'Gran Vía, Madrid'],
					],
				],
			],
		], JSON_THROW_ON_ERROR);

		$wantToGo = "Title,Note,URL,Tags,Comment\n"
			. "\"Starbucks\",\"Madrid branch\",\"https://www.google.com/maps/place/Starbucks+Madrid\",\"\",\"\"\n";
		$restaurants = "Title,Note,URL,Tags,Comment\n"
			. "\"Starbucks\",\"Barcelona branch\",\"https://www.google.com/maps/place/Starbucks+Barcelona\",\"\",\"\"\n";

		$zipBytes = self::makeZip([
			'Takeout/Maps (your places)/Saved Places.json' => $json,
			'Takeout/Saved/Want to go.csv' => $wantToGo,
			'Takeout/Saved/Restaurantes.csv' => $restaurants,
		]);

		$result = PlaceImportParser::parseArchive($zipBytes, 'cross-csv-ambiguous.zip');
		// 1 from JSON + 1 Madrid CSV + 1 Barcelona CSV = 3 separate places (no wrong cross-CSV merge!).
		$this->assertCount(3, $result['places']);
		$this->assertSame('Gran Vía, Madrid', $result['places'][0]['locationText']);
		$this->assertNull($result['places'][0]['description']);
		$this->assertSame('Madrid branch', $result['places'][1]['description']);
		$this->assertSame('Barcelona branch', $result['places'][2]['description']);
	}

	public function testDoesNotAutoMergeSameNameWithDifferentUrlsWhenCoordinatesAreMissing(): void {
		$json = json_encode([
			'type' => 'FeatureCollection',
			'features' => [
				[
					'type' => 'Feature',
					'geometry' => ['type' => 'Point', 'coordinates' => [-3.7038, 40.4168]],
					'properties' => [
						'name' => 'Café Central',
						'url' => 'https://cafecentral-madrid.example',
					],
				],
				[
					'type' => 'Feature',
					'geometry' => ['type' => 'Point', 'coordinates' => [16.3654, 48.2104]],
					'properties' => [
						'google_maps_url' => 'http://maps.google.com/?cid=7001',
						'location' => ['name' => 'Hotel Sacher', 'address' => 'Vienna'],
					],
				],
			],
		], JSON_THROW_ON_ERROR);

		$csv = "Title,Note,URL,Tags,Comment\n"
			// Same name, conflicting website URL -> must NOT merge!
			. "\"Café Central\",\"Vienna strudel\",\"https://cafecentral-vienna.example\",\"coffee\",\"\"\n"
			// Same name, conflicting Google Maps CID -> must NOT merge!
			. "\"Hotel Sacher\",\"Salzburg branch\",\"http://maps.google.com/?cid=7002\",\"hotel\",\"\"\n";

		$zipBytes = self::makeZip([
			'Takeout/Maps (your places)/Saved Places.json' => $json,
			'Takeout/Saved/Want to go.csv' => $csv,
		]);

		$result = PlaceImportParser::parseArchive($zipBytes, 'conflicting-urls.zip');
		$this->assertCount(4, $result['places']);
		$this->assertSame('https://cafecentral-madrid.example', $result['places'][0]['link']);
		$this->assertNull($result['places'][0]['description']);
		$this->assertSame('Vienna', $result['places'][1]['locationText']);
		$this->assertNull($result['places'][1]['description']);
		$this->assertSame('https://cafecentral-vienna.example', $result['places'][2]['link']);
		$this->assertSame('http://maps.google.com/?cid=7002', $result['places'][3]['link']);
	}

	public function testReadsCoordinatesWithADecimalComma(): void {
		$semicolons = PlaceImportParser::parse("Nombre;Latitud;Longitud\nPuerta del Sol;40,4168;-3,7038\n", 'excel.csv');
		$this->assertSame(40.4168, $semicolons['places'][0]['latitude']);
		$this->assertSame(-3.7038, $semicolons['places'][0]['longitude']);

		$quoted = PlaceImportParser::parse("Name,Latitude,Longitude\nPuerta del Sol,\"40,4168\",\"-3,7038\"\n", 'quoted.csv');
		$this->assertSame(40.4168, $quoted['places'][0]['latitude']);
		$this->assertSame(-3.7038, $quoted['places'][0]['longitude']);
	}

	public function testReadsSpanishTakeoutHeadersAndAccentedCapitals(): void {
		$takeout = PlaceImportParser::parse("Título,Nota,URL,Etiquetas,Comentario\nRamen,Sin picante,https://ramen.example,cena,Me lo dijo Ana\n", 'Quiero ir.csv');
		$this->assertSame('Ramen', $takeout['places'][0]['name']);
		$this->assertSame("Sin picante\nMe lo dijo Ana", $takeout['places'][0]['description']);
		$this->assertSame(['cena'], $takeout['places'][0]['tags']);

		$capitals = PlaceImportParser::parse("NOMBRE;DESCRIPCIÓN;CATEGORÍA;UBICACIÓN\nParador;Con piscina;hotel;Cuenca\n", 'lugares.csv');
		$this->assertSame('Con piscina', $capitals['places'][0]['description']);
		$this->assertSame('hotel', $capitals['places'][0]['category']);
		$this->assertSame('Cuenca', $capitals['places'][0]['locationText']);
	}

	public function testBlankCsvRowsAreNotCountedAsInvalid(): void {
		$result = PlaceImportParser::parse("Title,Note,URL,Tags,Comment\n,,,,\nRamen,,,,\n,Only a note,,,\n", 'Want to go.csv');
		$this->assertCount(1, $result['places']);
		$this->assertSame(1, $result['skippedInvalid'], 'Only the row that has a note but no name');
	}

	public function testClosingPointOfARingDoesNotMoveItsCentre(): void {
		$ring = [[1, 41], [1, 42], [2, 42], [2, 41], [1, 41]];
		foreach (['Polygon' => [$ring], 'MultiPolygon' => [[$ring]]] as $type => $coordinates) {
			$json = json_encode([
				'type' => 'Feature',
				'geometry' => ['type' => $type, 'coordinates' => $coordinates],
				'properties' => ['name' => 'Square'],
			], JSON_THROW_ON_ERROR);
			$place = PlaceImportParser::parse($json, 'area.geojson')['places'][0];
			$this->assertSame([41.5, 1.5], [$place['latitude'], $place['longitude']], $type);
		}
	}

	public function testMyMapsAreasUseTheirCentreAndRoutesAreNotPlaces(): void {
		$kml = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<kml xmlns="http://www.opengis.net/kml/2.2"><Document>
  <Placemark><name>Café</name><Point><coordinates>-8.6109,41.1496,0</coordinates></Point></Placemark>
  <Placemark><name>Directions to Braga</name><LineString><coordinates>-8.6109,41.1496,0 -8.4265,41.5454,0</coordinates></LineString></Placemark>
  <Placemark><name>Old town</name><Polygon>
    <outerBoundaryIs><LinearRing><coordinates>-8,41,0 -8,42,0 -7,42,0 -7,41,0 -8,41,0</coordinates></LinearRing></outerBoundaryIs>
  </Polygon></Placemark>
  <Placemark><name>Trail with a car park</name><MultiGeometry>
    <LineString><coordinates>1,1 2,2</coordinates></LineString><Point><coordinates>3,4</coordinates></Point>
  </MultiGeometry></Placemark>
  <Placemark><name>Only an address</name><address>Rua Augusta 1, Lisboa</address></Placemark>
</Document></kml>
XML;
		$result = PlaceImportParser::parse($kml, 'my-maps.kml');
		$this->assertSame(['Café', 'Old town', 'Trail with a car park', 'Only an address'], array_column($result['places'], 'name'));
		$this->assertSame(1, $result['skippedInvalid']);
		$this->assertSame([41.5, -7.5], [$result['places'][1]['latitude'], $result['places'][1]['longitude']]);
		$this->assertSame([4.0, 3.0], [$result['places'][2]['latitude'], $result['places'][2]['longitude']]);
		$this->assertNull($result['places'][3]['latitude']);
	}

	public function testGeoJsonRoutesAreNotPlaces(): void {
		$json = json_encode(['type' => 'FeatureCollection', 'features' => [
			['type' => 'Feature', 'geometry' => ['type' => 'LineString', 'coordinates' => [[1, 41], [2, 42]]], 'properties' => ['name' => 'Route']],
			['type' => 'Feature', 'geometry' => ['type' => 'Point', 'coordinates' => [1, 41]], 'properties' => ['name' => 'Start']],
		]], JSON_THROW_ON_ERROR);
		$result = PlaceImportParser::parse($json, 'route.geojson');
		$this->assertSame(['Start'], array_column($result['places'], 'name'));
		$this->assertSame(1, $result['skippedInvalid']);
	}

	public function testArchiveNamesTheListsItCouldNotRead(): void {
		$zipBytes = self::makeZip([
			'Takeout/Saved/Want to go.csv' => "Title,Note,URL,Tags,Comment\nRamen,,,,\n",
			'Takeout/Saved/Empty list.csv' => "Title,Note,URL,Tags,Comment\n",
			'Takeout/Saved/Unknown language.csv' => "Otsikko,Muistiinpano\nRavintola,Hyvä\n",
			'Takeout/My settings/preferences.json' => '{"theme": "dark"}',
		]);
		$result = PlaceImportParser::parseArchive($zipBytes, 'takeout.zip');
		$this->assertCount(1, $result['places']);
		$this->assertSame(['Unknown language.csv'], $result['skippedFiles']);

		$this->assertSame([], PlaceImportParser::parse("Name\nRamen\n", 'one.csv')['skippedFiles']);
	}

	public function testArchiveWithAFileOverTheLimitIsRejectedInsteadOfLosingThatFile(): void {
		$features = array_map(static fn (int $i): array => [
			'type' => 'Feature',
			'geometry' => ['type' => 'Point', 'coordinates' => [$i / 10, 10]],
			'properties' => ['name' => 'Place ' . $i],
		], range(0, PlaceImportParser::MAX_PLACES));
		$zipBytes = self::makeZip([
			'Takeout/Maps (your places)/Saved Places.json' => json_encode(['type' => 'FeatureCollection', 'features' => $features], JSON_THROW_ON_ERROR),
			'Takeout/Saved/Want to go.csv' => "Title,Note,URL,Tags,Comment\nRamen,,,,\n",
		]);
		try {
			PlaceImportParser::parseArchive($zipBytes, 'takeout.zip');
			$this->fail('Expected ValidationFailed');
		} catch (ValidationFailed $e) {
			$this->assertSame(['content' => 'At most 500 places per import'], $e->errors);
		}
	}

	public function testReadsSpanishFollowedPlacesCsvWithSitioColumnAndArchiveHardening(): void {
		$followedCsv = "Sitio,URL,Nota\n"
			. "\"Café de Oriente\",\"https://www.google.com/maps/place/Cafe+de+Oriente/@40.4179,-3.7131,17z\",\"Desayuno\"\n"
			. "\"La Mallorquina\",\"https://www.google.com/maps/place/La+Mallorquina\",\"Napolitanas\"\n";

		$standalone = PlaceImportParser::parse($followedCsv, 'Los sitios locales que has seguido.csv');
		$this->assertSame('csv', $standalone['format']);
		$this->assertCount(2, $standalone['places']);
		$this->assertSame('Café de Oriente', $standalone['places'][0]['name']);
		$this->assertSame(40.4179, $standalone['places'][0]['latitude']);
		$this->assertSame(-3.7131, $standalone['places'][0]['longitude']);
		$this->assertSame('Desayuno', $standalone['places'][0]['description']);
		$this->assertSame('La Mallorquina', $standalone['places'][1]['name']);

		// Same CSV inside a ZIP alongside a Windows-1252 CSV, BusinessName without space,
		// and a huge Spanish Location History file that must be ignored.
		$latin1Csv = mb_convert_encoding("Sitio,Nota\nBar Cañón,Tapas\n", 'Windows-1252', 'UTF-8');
		$businessNameJson = json_encode([
			'type' => 'FeatureCollection',
			'features' => [[
				'type' => 'Feature',
				'geometry' => ['type' => 'Point', 'coordinates' => [-3.7038, 40.4168]],
				'properties' => [
					'Location' => ['BusinessName' => 'Puerta del Sol', 'Address' => 'Madrid'],
				],
			]],
		], JSON_THROW_ON_ERROR);
		$zipBytes = self::makeZip([
			'Takeout/Maps/Los sitios locales que has seguido.csv' => $followedCsv,
			'Takeout/Guardado/Tapas.csv' => $latin1Csv,
			'Takeout/Maps (tus sitios)/Saved Places.json' => $businessNameJson,
			'Takeout/Historial de ubicaciones/Records.json' => str_repeat('x', PlaceImportParser::MAX_BYTES + 1024),
		]);
		$archive = PlaceImportParser::parseArchive($zipBytes, 'takeout.zip');
		$this->assertSame('takeout', $archive['format']);
		$this->assertSame([], $archive['skippedFiles']);
		$this->assertSame(
			['Puerta del Sol', 'Café de Oriente', 'La Mallorquina', 'Bar Cañón'],
			array_column($archive['places'], 'name'),
		);
	}

	public function testEmptySitioCsvIsValidAndSilentAndRealSpanishTakeoutFoldersAndHexCidsMerge(): void {
		// 17295021474934382781 === 0xf0044266043760bd (exceeds signed PHP_INT_MAX, tests exact 64-bit unsigned conversion).
		$savedPlacesJson = json_encode([
			'type' => 'FeatureCollection',
			'features' => [
				[
					'type' => 'Feature',
					'geometry' => ['type' => 'Point', 'coordinates' => [-3.6838, 40.4153]],
					'properties' => [
						'Google Maps URL' => 'http://maps.google.com/?cid=17295021474934382781',
						'Location' => [
							'Address' => 'Plaza de la Independencia, Madrid',
							'Business Name' => 'Retiro',
						],
						'Title' => 'Retiro',
					],
				],
				[
					'type' => 'Feature',
					'geometry' => ['type' => 'Point', 'coordinates' => [-3.7038, 40.4168]],
					'properties' => [
						'Location' => [
							'BusinessName' => 'Puerta del Sol',
							'Address' => 'Madrid',
						],
					],
				],
			],
		], JSON_THROW_ON_ERROR);

		$wantToGoCsv = "Título,Nota,URL,Etiquetas,Comentario\n"
			// Different display name than JSON, matched strictly by hex FTID -> unsigned 64-bit decimal CID.
			. "\"Parque del Retiro\",\"Dar un paseo\",\"https://www.google.com/maps/place/Parque+del+Retiro/data=!4m2!3m1!1s0xd42289a4a865227:0xf0044266043760bd\",\"\",\"\"\n"
			// Pin coordinates in !3d/!4d take precedence over viewport @lat,lon.
			. "\"Palacio Real\",\"\",\"https://www.google.com/maps/place/Palacio+Real/@40.4200,-3.7100,15z/data=!4m6!3m5!1s0xd42287e9d8d91d7:0x1111111111111111!8m2!3d40.4180!4d-3.7143\",\"\",\"\"\n"
			// Bare FTID without coords anywhere: must keep place, address/note and link, never invent coords.
			. "\"Café Sin Coordenadas\",\"Reservar\",\"https://www.google.com/maps/place/Cafe/data=!4m2!3m1!1s0xd42287e9d8d91d7:0x2222222222222222\",\"\",\"\"\n";

		$favoritesCsv = "Sitio,Dirección,URL\n"
			. "\"Starbucks\",\"Calle Gran Vía 1\",\"https://www.google.com/maps/place/Starbucks/data=!4m2!3m1!1s0xd42287e9d8d91d7:0x3333333333333333\"\n"
			. "\"Starbucks\",\"Passeig de Gràcia 2\",\"https://www.google.com/maps/place/Starbucks/data=!4m2!3m1!1s0x12a4a2f1602b4819:0x4444444444444444\"\n";

		$zipBytes = self::makeZip([
			'Takeout/Maps (Tus sitios)/Sitios guardados.json' => $savedPlacesJson,
			'Takeout/Save/Quiero ir.csv' => $wantToGoCsv,
			'Takeout/Save/Favoritos.csv' => $favoritesCsv,
			// Header-only followed places CSV must be treated as valid & empty (NOT reported in skippedFiles).
			'Takeout/Maps/Los sitios locales que has seguido/Los sitios locales que has seguido.csv' => "Sitio,Dirección,URL\n",
		]);

		$result = PlaceImportParser::parseArchive($zipBytes, 'takeout.zip');
		$this->assertSame('takeout', $result['format']);
		$this->assertSame([], $result['skippedFiles']);

		$byName = [];
		foreach ($result['places'] as $place) {
			$byName[$place['name']][] = $place;
		}

		// Retiro merged with "Parque del Retiro" via exact 64-bit hex CID match: keeps coords + gets CSV note/tag/status.
		$this->assertArrayNotHasKey('Parque del Retiro', $byName);
		$this->assertCount(1, $byName['Retiro']);
		$retiro = $byName['Retiro'][0];
		$this->assertSame(40.4153, $retiro['latitude']);
		$this->assertSame(-3.6838, $retiro['longitude']);
		$this->assertSame('Plaza de la Independencia, Madrid', $retiro['locationText']);
		$this->assertSame('Dar un paseo', $retiro['description']);
		$this->assertSame('planned', $retiro['status']);
		$this->assertSame(['Quiero ir'], $retiro['tags']);

		// BusinessName without space parsed cleanly.
		$this->assertCount(1, $byName['Puerta del Sol']);
		$this->assertSame(40.4168, $byName['Puerta del Sol'][0]['latitude']);

		// !3d/!4d pin coordinates extracted accurately (not camera viewport @40.4200,-3.7100).
		$this->assertCount(1, $byName['Palacio Real']);
		$this->assertSame(40.418, $byName['Palacio Real'][0]['latitude']);
		$this->assertSame(-3.7143, $byName['Palacio Real'][0]['longitude']);

		// Bare FTID entry keeps name, note and link without inventing coordinates.
		$this->assertCount(1, $byName['Café Sin Coordenadas']);
		$noCoords = $byName['Café Sin Coordenadas'][0];
		$this->assertNull($noCoords['latitude']);
		$this->assertNull($noCoords['longitude']);
		$this->assertSame('Reservar', $noCoords['description']);
		$this->assertSame('https://www.google.com/maps/place/Cafe/data=!4m2!3m1!1s0xd42287e9d8d91d7:0x2222222222222222', $noCoords['link']);

		// Same-name entries with distinct hex CIDs stay separate and preserve addresses & links.
		$this->assertCount(2, $byName['Starbucks']);
		$this->assertSame('Calle Gran Vía 1', $byName['Starbucks'][0]['locationText']);
		$this->assertNull($byName['Starbucks'][0]['latitude']);
		$this->assertSame('Passeig de Gràcia 2', $byName['Starbucks'][1]['locationText']);
		$this->assertNull($byName['Starbucks'][1]['latitude']);
	}
}
