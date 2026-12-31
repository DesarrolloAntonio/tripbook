<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Integration\Controller;

final class PlaceImportControllerTest extends OcsHttpTestCase {
	public function testPreviewFlagsDuplicatesAndImportCreatesPlacesWithCollectionAndSyncs(): void {
		$existing = $this->request('POST', '/places', [
			'name' => 'Prado Museum',
			'latitude' => 40.4138,
			'longitude' => -3.6921,
			'link' => 'https://www.museodelprado.es',
		]);
		$this->assertSame(201, $existing['status']);
		$existingAccented = $this->request('POST', '/places', [
			'name' => 'Café Central',
		]);
		$this->assertSame(201, $existingAccented['status']);

		$collectionRes = $this->request('POST', '/collections', ['name' => 'Madrid Favorites']);
		$this->assertSame(201, $collectionRes['status']);
		$collection = $collectionRes['data'];
		$otherCollection = $this->request('POST', '/collections', ['name' => 'Other'], [], $this->otherUserId)['data'];
		$categoryRes = $this->request('POST', '/categories', ['name' => 'Viewpoints', 'icon' => 'binoculars', 'color' => 'teal']);
		$this->assertSame(201, $categoryRes['status']);
		$category = $categoryRes['data'];

		$geojson = json_encode([
			'type' => 'FeatureCollection',
			'features' => [
				[
					'type' => 'Feature',
					'geometry' => ['type' => 'Point', 'coordinates' => [-3.69215, 40.41382]],
					'properties' => ['name' => 'Prado Museum'],
				],
				[
					'type' => 'Feature',
					'geometry' => ['type' => 'Point', 'coordinates' => [-3.6838, 40.4153]],
					'properties' => ['name' => 'Retiro Park', 'tags' => ['park']],
				],
				[
					'type' => 'Feature',
					'geometry' => ['type' => 'Point', 'coordinates' => [-3.6838, 40.4153]],
					'properties' => ['name' => 'Retiro Park'],
				],
				[
					'type' => 'Feature',
					'geometry' => null,
					'properties' => ['name' => 'Cafe Central'],
				],
			],
		], JSON_THROW_ON_ERROR);

		$preview = $this->request('POST', '/places/import/preview', [
			'content' => $geojson,
			'fileName' => 'Saved Places.json',
		]);
		$this->assertSame(200, $preview['status'], json_encode($preview['data']));
		$this->assertSame('geojson', $preview['data']['format']);
		$this->assertSame(4, $preview['data']['total']);
		$this->assertSame(3, $preview['data']['duplicateCount']);
		$this->assertTrue($preview['data']['places'][0]['duplicate']);
		$this->assertSame('Prado Museum', $preview['data']['places'][0]['duplicateOf']);
		$this->assertFalse($preview['data']['places'][1]['duplicate']);
		$this->assertTrue($preview['data']['places'][2]['duplicate']);
		$this->assertTrue($preview['data']['places'][3]['duplicate'], 'Accented vs unaccented name without coords must match as duplicate');
		$this->assertSame('Café Central', $preview['data']['places'][3]['duplicateOf']);

		// Rejects another user's collection or unknown category.
		$badCol = $this->request('POST', '/places/import', [
			'places' => [$preview['data']['places'][1]],
			'collectionId' => $otherCollection['id'],
		]);
		$this->assertSame(400, $badCol['status']);
		$badCat = $this->request('POST', '/places/import', [
			'places' => [$preview['data']['places'][1]],
			'category' => 'not-a-category',
		]);
		$this->assertSame(400, $badCat['status']);

		// Import the non-duplicate place with custom category, collection, and extra tag.
		$cursorBefore = (int)$this->request('GET', '/sync/pull?cursor=0')['data']['cursor'];
		$imported = $this->request('POST', '/places/import', [
			'places' => [$preview['data']['places'][1]],
			'status' => 'visited',
			'category' => $category['id'],
			'collectionId' => $collection['id'],
			'tags' => ['madrid'],
		]);
		$this->assertSame(201, $imported['status'], json_encode($imported['data']));
		$this->assertSame(1, $imported['data']['created']);
		$this->assertSame(0, $imported['data']['skipped']);
		$this->assertSame(0, $imported['data']['collectionFailed']);
		$this->assertCount(1, $imported['data']['placeIds']);
		$newPlaceId = (string)$imported['data']['placeIds'][0];

		// Verify the imported place is in the collection with merged tags, status, category, and in /sync/pull.
		$listed = $this->request('GET', '/places?collection=' . $collection['id'])['data'];
		$this->assertCount(1, $listed);
		$this->assertSame($newPlaceId, $listed[0]['id']);
		$this->assertSame('visited', $listed[0]['status']);
		$this->assertSame($category['id'], $listed[0]['category']);
		$this->assertSame(['park', 'madrid'], $listed[0]['tags']);

		$pull = $this->request('GET', '/sync/pull?cursor=' . $cursorBefore)['data'];
		$this->assertCount(1, $pull['changes']['places']);
		$this->assertSame($newPlaceId, $pull['changes']['places'][0]['id']);
		$this->assertCount(1, $pull['changes']['memberships']);
		$this->assertSame($collection['id'], $pull['changes']['memberships'][0]['collectionId']);
	}

	public function testPreviewAcceptsBase64GoogleTakeoutZipArchive(): void {
		$this->request('POST', '/places', [
			'name' => 'Museo Nacional del Prado',
			'latitude' => 40.41378,
			'longitude' => -3.69212,
		]);

		$tmp = tempnam(sys_get_temp_dir(), 'tripbook-takeout-');
		$this->assertIsString($tmp);
		$zip = new \ZipArchive();
		$this->assertTrue($zip->open($tmp, \ZipArchive::CREATE | \ZipArchive::OVERWRITE));
		$zip->addFromString('Takeout/Maps (your places)/Saved Places.json', (string)file_get_contents(__DIR__ . '/../../fixtures/import/google-takeout-saved-places.json'));
		$zip->addFromString('Takeout/Saved/Want to go.csv', (string)file_get_contents(__DIR__ . '/../../fixtures/import/google-takeout-list.csv'));
		$zip->close();
		$zipBytes = (string)file_get_contents($tmp);
		@unlink($tmp);

		$preview = $this->request('POST', '/places/import/preview', [
			'content' => base64_encode($zipBytes),
			'fileName' => 'takeout.zip',
			'encoding' => 'base64',
		]);
		$this->assertSame(200, $preview['status'], json_encode($preview['data']));
		$this->assertSame('takeout', $preview['data']['format']);
		$this->assertSame(5, $preview['data']['total']);
		$this->assertSame(1, $preview['data']['duplicateCount']);
		$this->assertTrue($preview['data']['places'][0]['duplicate']);

		$badEnc = $this->request('POST', '/places/import/preview', [
			'content' => 'abc',
			'encoding' => 'hex',
		]);
		$this->assertSame(400, $badEnc['status']);
	}

	public function testPreviewImportsFollowedPlacesCsvFromTakeoutZipAndExplainsEmptyArchive(): void {
		$buildZip = function (array $entries): string {
			$tmp = tempnam(sys_get_temp_dir(), 'tripbook-takeout-sitio-');
			$this->assertIsString($tmp);
			$zip = new \ZipArchive();
			$this->assertTrue($zip->open($tmp, \ZipArchive::CREATE | \ZipArchive::OVERWRITE));
			foreach ($entries as $name => $content) {
				$zip->addFromString($name, $content);
			}
			$zip->close();
			$bytes = (string)file_get_contents($tmp);
			@unlink($tmp);
			return $bytes;
		};

		// A Takeout ZIP containing Spanish "Los sitios locales que has seguido.csv" with `Sitio` header.
		$followedZip = $buildZip([
			'Takeout/Maps/Los sitios locales que has seguido.csv' => "Sitio,URL\n\"Librería Central\",\"https://www.google.com/maps/place/Libreria+Central/@40.421,-3.702,17z\"\n",
			'Takeout/Maps/Perfiles de vehículos.csv' => "Tipo de motor\n",
		]);
		$preview = $this->request('POST', '/places/import/preview', [
			'content' => base64_encode($followedZip),
			'fileName' => 'takeout-maps.zip',
			'encoding' => 'base64',
		]);
		$this->assertSame(200, $preview['status'], json_encode($preview['data']));
		$this->assertSame('takeout', $preview['data']['format']);
		$this->assertSame(1, $preview['data']['total']);
		$this->assertSame('Librería Central', $preview['data']['places'][0]['name']);
		$this->assertSame(40.421, $preview['data']['places'][0]['latitude']);

		// A valid Takeout ZIP with only empty / non-place files returns the specific empty-archive error.
		$emptyZip = $buildZip([
			'Takeout/Maps/Los sitios locales que has seguido.csv' => "Sitio\n",
			'Takeout/Maps/Perfiles de vehículos.csv' => "Tipo de motor\n",
		]);
		$emptyRes = $this->request('POST', '/places/import/preview', [
			'content' => base64_encode($emptyZip),
			'fileName' => 'takeout-empty.zip',
			'encoding' => 'base64',
		]);
		$this->assertSame(400, $emptyRes['status'], json_encode($emptyRes['data']));
		$this->assertSame('No saved places found in this archive', $emptyRes['data']['errors']['content'] ?? null);
	}

	public function testPreviewAndImportSpanishTakeoutSaveAndMapsTusSitiosWithEmptySitioCsv(): void {
		$tmp = tempnam(sys_get_temp_dir(), 'tripbook-takeout-es-');
		$this->assertIsString($tmp);
		$zip = new \ZipArchive();
		$this->assertTrue($zip->open($tmp, \ZipArchive::CREATE | \ZipArchive::OVERWRITE));
		$zip->addFromString('Takeout/Maps (Tus sitios)/Sitios guardados.json', json_encode([
			'type' => 'FeatureCollection',
			'features' => [[
				'type' => 'Feature',
				'geometry' => ['type' => 'Point', 'coordinates' => [-3.6921, 40.4138]],
				'properties' => [
					'Title' => 'Museo del Prado',
					'Google Maps URL' => 'http://maps.google.com/?cid=17295021474934382781',
					'Location' => ['Address' => 'Calle de Ruiz de Alarcón 23, Madrid'],
				],
			]],
		], JSON_THROW_ON_ERROR));
		$zip->addFromString(
			'Takeout/Save/Quiero ir.csv',
			"Título,Nota,URL,Etiquetas,Comentario\n"
				. "\"Prado\",\"Ver Las Meninas\",\"https://www.google.com/maps/place/Museo+del+Prado/data=!4m2!3m1!1s0xd42289d65d5f5b9:0xf0044266043760bd\",\"\",\"\"\n"
				. "\"Restaurante Botín\",\"\",\"https://www.google.com/maps/place/Botin/data=!4m6!3m5!1s0xd42287e9d8d91d7:0x1111111111111111!8m2!3d40.4141!4d-3.7081\",\"\",\"\"\n",
		);
		$zip->addFromString(
			'Takeout/Save/Favoritos.csv',
			"Sitio,Dirección,URL\n"
				. "\"Chocolatería San Ginés\",\"Pasadizo de San Ginés 5, Madrid\",\"https://www.google.com/maps/place/San+Gines/data=!4m2!3m1!1s0xd42287e9d8d91d7:0x5555555555555555\"\n",
		);
		$zip->addFromString(
			'Takeout/Maps/Los sitios locales que has seguido/Los sitios locales que has seguido.csv',
			"Sitio,Dirección,URL\n",
		);
		$zip->close();
		$zipBytes = (string)file_get_contents($tmp);
		@unlink($tmp);

		$preview = $this->request('POST', '/places/import/preview', [
			'content' => base64_encode($zipBytes),
			'fileName' => 'takeout-es.zip',
			'encoding' => 'base64',
		]);
		$this->assertSame(200, $preview['status'], json_encode($preview['data']));
		$this->assertSame('takeout', $preview['data']['format']);
		$this->assertSame([], $preview['data']['skippedFiles']);
		$this->assertSame(3, $preview['data']['total']);

		$byName = [];
		foreach ($preview['data']['places'] as $place) {
			$byName[$place['name']] = $place;
		}
		// Merged by 64-bit hex CID: keeps JSON coords & address plus CSV note/tag/status.
		$this->assertSame(40.4138, $byName['Museo del Prado']['latitude']);
		$this->assertSame(-3.6921, $byName['Museo del Prado']['longitude']);
		$this->assertSame('Ver Las Meninas', $byName['Museo del Prado']['description']);
		$this->assertSame(['Quiero ir'], $byName['Museo del Prado']['tags']);
		$this->assertSame('planned', $byName['Museo del Prado']['status']);

		// Extracted from !3d/!4d in Google Maps URL.
		$this->assertSame(40.4141, $byName['Restaurante Botín']['latitude']);
		$this->assertSame(-3.7081, $byName['Restaurante Botín']['longitude']);

		// Bare FTID without coords: preserved with address and link, null coordinates.
		$this->assertNull($byName['Chocolatería San Ginés']['latitude']);
		$this->assertNull($byName['Chocolatería San Ginés']['longitude']);
		$this->assertSame('Pasadizo de San Ginés 5, Madrid', $byName['Chocolatería San Ginés']['locationText']);
		$this->assertSame(
			'https://www.google.com/maps/place/San+Gines/data=!4m2!3m1!1s0xd42287e9d8d91d7:0x5555555555555555',
			$byName['Chocolatería San Ginés']['link'],
		);

		// Importing all three persists both located and coordinate-less places cleanly.
		$imported = $this->request('POST', '/places/import', [
			'places' => $preview['data']['places'],
		]);
		$this->assertSame(201, $imported['status'], json_encode($imported['data']));
		$this->assertSame(3, $imported['data']['created']);
	}
}
