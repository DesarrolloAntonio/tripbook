#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/*
 * Fills a Tripbook account with demo data through the REST API: twelve world-famous public
 * places with generated placeholder photos, three collections and a home. Running it again
 * adds only what is missing.
 *
 *   php scripts/seed-demo.php http://localhost:8089
 *
 * The account is NC_USER / NC_PASS (default admin / admin, the development install of
 * scripts/dev-setup.sh). Drive times are computed by background jobs once the home is set.
 */

const HOME = ['lat' => 48.1371, 'lon' => 11.5754, 'label' => 'Munich, Germany'];

const PHOTO_WIDTH = 480;
const PHOTO_HEIGHT = 320;

/** Hues of the two placeholder photos of every place, in degrees. */
const PHOTO_HUE_STEPS = [0, 40];

const COLLECTIONS = [
	'Cities and monuments' => 'Landmarks that shape a skyline.',
	'Nature' => 'Waterfalls, lakes and canyons.',
	'Ancient wonders' => 'Places that are centuries or millennia old.',
];

const PLACES = [
	[
		'name' => 'Eiffel Tower',
		'description' => "Wrought-iron lattice tower on the Champ de Mars, completed in 1889.\n\n- Go up at sunset for the views\n- The lights sparkle every hour after dark",
		'latitude' => 48.8584, 'longitude' => 2.2945, 'locationText' => 'Paris, France',
		'category' => 'place', 'status' => 'visited', 'rating' => 5, 'tags' => ['landmark', 'city'],
		'collection' => 'Cities and monuments',
	],
	[
		'name' => 'Colosseum',
		'description' => "The largest amphitheatre of the Roman Empire, opened in 80 AD.\n\n- Book the underground tour in advance",
		'latitude' => 41.8902, 'longitude' => 12.4922, 'locationText' => 'Rome, Italy',
		'category' => 'place', 'status' => 'visited', 'rating' => 5, 'tags' => ['landmark', 'history'],
		'collection' => 'Ancient wonders',
	],
	[
		'name' => 'Machu Picchu',
		'description' => "Inca citadel high in the Andes, built in the 15th century.\n\n- Entry is by timed ticket\n- The train from Cusco takes a few hours",
		'latitude' => -13.1631, 'longitude' => -72.5450, 'locationText' => 'Cusco Region, Peru',
		'category' => 'place', 'status' => 'planned', 'rating' => null, 'tags' => ['history', 'mountains'],
		'collection' => 'Ancient wonders',
	],
	[
		'name' => 'Fushimi Inari Shrine',
		'description' => "Shinto shrine known for thousands of vermilion torii gates along a forest trail.\n\n- Quietest early in the morning",
		'latitude' => 34.9671, 'longitude' => 135.7727, 'locationText' => 'Kyoto, Japan',
		'category' => 'place', 'status' => 'planned', 'rating' => null, 'tags' => ['shrine', 'hiking'],
		'collection' => 'Cities and monuments',
	],
	[
		'name' => 'Grand Canyon',
		'description' => "A mile-deep canyon carved by the Colorado River.\n\n- Rim trails are short and mostly flat\n- Sunrise at Mather Point",
		'latitude' => 36.1069, 'longitude' => -112.1129, 'locationText' => 'Arizona, United States',
		'category' => 'route', 'status' => 'planned', 'rating' => null, 'tags' => ['canyon', 'hiking'],
		'collection' => 'Nature',
	],
	[
		'name' => 'Sagrada Família',
		'description' => "Basilica designed by Antoni Gaudí, under construction since 1882.\n\n- Tickets sell out days ahead",
		'latitude' => 41.4036, 'longitude' => 2.1744, 'locationText' => 'Barcelona, Spain',
		'category' => 'place', 'status' => 'visited', 'rating' => 4, 'tags' => ['landmark', 'architecture'],
		'collection' => 'Cities and monuments',
	],
	[
		'name' => 'Neuschwanstein Castle',
		'description' => "Nineteenth-century palace on a rugged hill above the Alpine foothills.\n\n- Tours are guided and timed\n- Marienbrücke has the classic view",
		'latitude' => 47.5576, 'longitude' => 10.7498, 'locationText' => 'Schwangau, Germany',
		'category' => 'tour', 'status' => 'visited', 'rating' => 4, 'tags' => ['castle', 'alps'],
		'collection' => 'Cities and monuments',
	],
	[
		'name' => 'Petra',
		'description' => "Rock-cut city of the Nabataeans, reached through a narrow canyon.\n\n- Plan a full day for the walk",
		'latitude' => 30.3285, 'longitude' => 35.4444, 'locationText' => 'Ma\'an Governorate, Jordan',
		'category' => 'tour', 'status' => 'planned', 'rating' => null, 'tags' => ['history', 'desert'],
		'collection' => 'Ancient wonders',
	],
	[
		'name' => 'Oia, Santorini',
		'description' => "Whitewashed village on the rim of a flooded volcanic caldera.\n\n- Sunset draws crowds: arrive early",
		'latitude' => 36.4618, 'longitude' => 25.3753, 'locationText' => 'Santorini, Greece',
		'category' => 'hotel', 'status' => 'planned', 'rating' => null, 'tags' => ['village', 'sea view'],
		'collection' => 'Cities and monuments',
	],
	[
		'name' => 'Lake Louise',
		'description' => "Glacial lake in Banff National Park with a turquoise colour in summer.\n\n- Paths around the shore are flat\n- Parking fills early",
		'latitude' => 51.4254, 'longitude' => -116.1773, 'locationText' => 'Alberta, Canada',
		'category' => 'general', 'status' => 'visited', 'rating' => 5, 'tags' => ['lake', 'mountains'],
		'collection' => 'Nature',
	],
	[
		'name' => 'Iguazú Falls',
		'description' => "A system of about 275 waterfalls on the border of Argentina and Brazil.\n\n- Walkways reach the edge of the Devil's Throat",
		'latitude' => -25.6953, 'longitude' => -54.4367, 'locationText' => 'Misiones, Argentina',
		'category' => 'general', 'status' => 'planned', 'rating' => null, 'tags' => ['waterfall', 'rainforest'],
		'collection' => 'Nature',
	],
	[
		'name' => 'Plitvice Lakes',
		'description' => "Sixteen terraced lakes joined by waterfalls, linked by wooden boardwalks.\n\n- Flat boardwalk routes of one to four hours",
		'latitude' => 44.8654, 'longitude' => 15.5820, 'locationText' => 'Lika-Senj, Croatia',
		'category' => 'route', 'status' => 'visited', 'rating' => 5, 'tags' => ['lake', 'waterfall', 'hiking'],
		'collection' => 'Nature',
	],
];

/** A request to the Tripbook REST API; a failure stops the script with the server's answer. */
final class TripbookApi {
	public function __construct(
		private readonly string $baseUrl,
		private readonly string $user,
		private readonly string $password,
	) {
	}

	/** @return array<string, mixed>|list<array<string, mixed>> the `data` of the OCS answer */
	public function send(string $method, string $path, ?array $json = null, ?string $imageBytes = null, ?int $ifMatchVersion = null): array {
		$headers = [
			'OCS-APIRequest: true',
			'Accept: application/json',
			'Authorization: Basic ' . base64_encode($this->user . ':' . $this->password),
		];
		if ($ifMatchVersion !== null) {
			$headers[] = 'If-Match: "' . $ifMatchVersion . '"';
		}
		$body = $imageBytes;
		if ($json !== null) {
			$headers[] = 'Content-Type: application/json';
			$body = json_encode($json, JSON_THROW_ON_ERROR);
		} elseif ($imageBytes !== null) {
			$headers[] = 'Content-Type: image/png';
		}
		$context = stream_context_create(['http' => [
			'method' => $method,
			'header' => implode("\r\n", $headers),
			'content' => $body ?? '',
			'ignore_errors' => true,
		]]);
		$url = rtrim($this->baseUrl, '/') . '/ocs/v2.php/apps/tripbook/api/v1/' . ltrim($path, '/');
		$answer = file_get_contents($url, false, $context);
		$status = (int)(explode(' ', $http_response_header[0] ?? '')[1] ?? 0);
		if ($answer === false || $status < 200 || $status >= 300) {
			throw new RuntimeException("$method $path failed with status $status: " . (string)$answer);
		}
		return json_decode($answer, true, 512, JSON_THROW_ON_ERROR)['ocs']['data'];
	}
}

/** A PNG of a vertical gradient, made with zlib only so that the script needs no image library. */
function gradientPng(int $hue): string {
	// Every scanline starts with its filter type 0 (none).
	$rows = '';
	for ($y = 0; $y < PHOTO_HEIGHT; $y++) {
		$lightness = 0.35 + 0.35 * $y / PHOTO_HEIGHT;
		[$red, $green, $blue] = hslToRgb($hue, 0.55, $lightness);
		$rows .= "\0" . str_repeat(chr($red) . chr($green) . chr($blue), PHOTO_WIDTH);
	}
	$header = pack('NNCCCCC', PHOTO_WIDTH, PHOTO_HEIGHT, 8, 2, 0, 0, 0);
	return "\x89PNG\r\n\x1a\n" . pngChunk('IHDR', $header) . pngChunk('IDAT', gzcompress($rows)) . pngChunk('IEND', '');
}

function pngChunk(string $type, string $data): string {
	return pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
}

/** @return array{int, int, int} */
function hslToRgb(int $hue, float $saturation, float $lightness): array {
	$chroma = (1 - abs(2 * $lightness - 1)) * $saturation;
	$channel = static function (int $offset) use ($hue, $lightness, $chroma): int {
		$k = fmod($offset + $hue / 30, 12);
		return (int)round(255 * ($lightness - $chroma / 2 * max(-1, min($k - 3, 9 - $k, 1))));
	};
	return [$channel(0), $channel(8), $channel(4)];
}

/** The hue of a place's photos: the same place always looks the same. */
function hueOf(string $name, int $step): int {
	return (crc32($name) + $step) % 360;
}

function say(string $message): void {
	fwrite(STDOUT, $message . "\n");
}

/** @return array<string, string> ids by name */
function idsByName(array $rows): array {
	return array_column($rows, 'id', 'name');
}

function ensureCollections(TripbookApi $api): array {
	$ids = idsByName($api->send('GET', 'collections'));
	foreach (COLLECTIONS as $name => $description) {
		if (!isset($ids[$name])) {
			$ids[$name] = $api->send('POST', 'collections', ['name' => $name, 'description' => $description])['id'];
			say("Created collection $name");
		}
	}
	return $ids;
}

function ensurePlace(TripbookApi $api, array $place, array $existingIds): string {
	if (isset($existingIds[$place['name']])) {
		return $existingIds[$place['name']];
	}
	$fields = array_diff_key($place, ['collection' => true]);
	$id = $api->send('POST', 'places', array_filter($fields, static fn (mixed $value): bool => $value !== null))['id'];
	say("Created place {$place['name']}");
	return $id;
}

function ensurePhotos(TripbookApi $api, string $placeId, string $placeName): void {
	$photos = $api->send('GET', "places/$placeId/photos");
	if ($photos === []) {
		$photos = uploadPlaceholderPhotos($api, $placeId, $placeName);
		say("Added photos to $placeName");
	}
	ensureCover($api, $placeId, $photos[0]['id']);
}

/** @return list<array<string, mixed>> the created photos */
function uploadPlaceholderPhotos(TripbookApi $api, string $placeId, string $placeName): array {
	$photos = [];
	foreach (PHOTO_HUE_STEPS as $position => $step) {
		$photo = $api->send('POST', "places/$placeId/photos", ['position' => $position, 'caption' => "$placeName, placeholder photo " . ($position + 1)]);
		$api->send('PUT', "photos/{$photo['id']}/content", null, gradientPng(hueOf($placeName, $step)));
		$photos[] = $photo;
	}
	return $photos;
}

function ensureCover(TripbookApi $api, string $placeId, string $photoId): void {
	// Read after the uploads: they changed the place's version.
	$place = $api->send('GET', "places/$placeId");
	if ($place['coverPhotoId'] === null) {
		$api->send('PUT', "places/$placeId", ['coverPhotoId' => $photoId], null, $place['version']);
	}
}

function ensureMembership(TripbookApi $api, string $placeId, string $collectionId): void {
	$existing = $api->send('GET', 'memberships?' . http_build_query(['placeId' => $placeId, 'collectionId' => $collectionId]));
	if ($existing === []) {
		$api->send('POST', 'memberships', ['placeId' => $placeId, 'collectionId' => $collectionId]);
	}
}

function main(array $arguments): int {
	if (count($arguments) !== 2) {
		fwrite(STDERR, "Usage: php scripts/seed-demo.php <nextcloud-url>\n");
		return 1;
	}
	$api = new TripbookApi($arguments[1], getenv('NC_USER') ?: 'admin', getenv('NC_PASS') ?: 'admin');

	$collectionIds = ensureCollections($api);
	$placeIds = idsByName($api->send('GET', 'places'));
	foreach (PLACES as $place) {
		$placeId = ensurePlace($api, $place, $placeIds);
		ensurePhotos($api, $placeId, $place['name']);
		ensureMembership($api, $placeId, $collectionIds[$place['collection']]);
	}
	$api->send('PUT', 'settings', ['home' => HOME]);
	say('Done: ' . count(PLACES) . ' places, ' . count(COLLECTIONS) . ' collections, home set to ' . HOME['label']);
	return 0;
}

exit(main($argv));
