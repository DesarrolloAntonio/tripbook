#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/*
 * Fills a Tripbook account with demo data through the REST API: twelve famous European places
 * (scripts/demo/data.php) with a credited photo from Wikimedia Commons each (generated
 * placeholder photos when Commons cannot be reached), three collections, three demo trips
 * (two documented with geotagged Wikimedia Commons photos and Markdown notes, one shared
 * publicly, plus one upcoming planned trip without photos) and, when the account has none, a
 * home. Running it again adds only what is missing.
 *
 *   php scripts/seed-demo.php http://localhost:8089
 *
 * The account is NC_USER / NC_PASS. Only for a server on this machine they default to
 * admin / admin, the development install of scripts/dev-setup.sh: no other server is tried
 * with a guessed password. Drive times are computed by background jobs once the home is set.
 */

require_once __DIR__ . '/demo/data.php';
require_once __DIR__ . '/demo/TripbookApi.php';
require_once __DIR__ . '/demo/NextcloudFiles.php';
require_once __DIR__ . '/demo/commons-photo.php';
require_once __DIR__ . '/demo/placeholder-photo.php';
require_once __DIR__ . '/demo/exif-jpeg.php';

/** The account of the development install, assumed only on the hosts below. */
const DEV_ACCOUNT = ['admin', 'admin'];
const LOCAL_HOSTS = ['localhost', '127.0.0.1', '[::1]'];

/** Hues of the placeholder photos of a place, in degrees. */
const PLACEHOLDER_HUE_STEPS = [0, 40];

function say(string $message): void {
	fwrite(STDOUT, $message . "\n");
}

/** @return array<string, string> ids by name */
function idsByName(array $rows): array {
	return array_column($rows, 'id', 'name');
}

function ensureCollections(TripbookApi $api): array {
	$ids = idsByName($api->send('GET', 'collections'));
	foreach (DEMO_COLLECTIONS as $name => $description) {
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
	$fields = array_diff_key($place, ['collection' => true, 'commonsFile' => true]);
	$id = $api->send('POST', 'places', array_filter($fields, static fn (mixed $value): bool => $value !== null))['id'];
	say("Created place {$place['name']}");
	return $id;
}

function ensurePhotos(TripbookApi $api, string $placeId, array $place): void {
	$photos = $api->send('GET', "places/$placeId/photos");
	if ($photos === []) {
		$photos = addPhotos($api, $placeId, $place);
	}
	ensureCover($api, $placeId, $photos[0]['id']);
}

/** @return list<array<string, mixed>> the created photos: the Commons photo, else placeholders */
function addPhotos(TripbookApi $api, string $placeId, array $place): array {
	try {
		$photo = $api->send('POST', "places/$placeId/photos/import", commonsPhoto($place['commonsFile']));
		say("Imported the photo of {$place['name']} from Wikimedia Commons");
		return [$photo];
	} catch (RuntimeException $e) {
		say("No Commons photo for {$place['name']} ({$e->getMessage()}): adding placeholders");
		return uploadPlaceholderPhotos($api, $placeId, $place['name']);
	}
}

/** @return list<array<string, mixed>> the created photos */
function uploadPlaceholderPhotos(TripbookApi $api, string $placeId, string $placeName): array {
	$photos = [];
	foreach (PLACEHOLDER_HUE_STEPS as $position => $step) {
		$photo = $api->send('POST', "places/$placeId/photos", ['position' => $position, 'caption' => "$placeName, placeholder photo " . ($position + 1)]);
		$api->send('PUT', "photos/{$photo['id']}/content", null, gradientPng(hueOf($placeName, $step)));
		$photos[] = $photo;
	}
	return $photos;
}

function ensureCover(TripbookApi $api, string $placeId, string $photoId): void {
	// Read after the photos were added: they changed the place's version.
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

/** Sets the demo home only on an account without one: an existing home stays. */
function ensureHome(TripbookApi $api): void {
	if ($api->send('GET', 'settings')['home'] === null) {
		$api->send('PUT', 'settings', ['home' => DEMO_HOME]);
		say('Home set to ' . DEMO_HOME['label']);
	}
}

/**
 * Ensures the demo trips exist (two documented with Commons photos, one planned without photos).
 *
 * @param array<string, string> $placeIds
 */
function ensureTrips(TripbookApi $api, NextcloudFiles $files, array $placeIds): void {
	$existing = idsByName($api->send('GET', 'trips') ?? []);
	foreach (DEMO_TRIPS as $tripDef) {
		$name = $tripDef['name'];
		if (isset($existing[$name])) {
			$tripId = $existing[$name];
		} else {
			$tripId = createDemoTrip($api, $files, $tripDef, $placeIds);
		}
		if (($tripDef['share'] ?? false) === true) {
			ensureTripShare($api, $tripId, $name);
		}
	}
}

/**
 * Creates one demo trip with either uploaded geotagged photos or planned stops.
 *
 * @param array<string, mixed> $tripDef
 * @param array<string, string> $placeIds
 */
function createDemoTrip(TripbookApi $api, NextcloudFiles $files, array $tripDef, array $placeIds): string {
	$payload = array_filter([
		'name' => $tripDef['name'],
		'startDate' => $tripDef['startDate'] ?? null,
		'endDate' => $tripDef['endDate'] ?? null,
		'notes' => $tripDef['notes'] ?? null,
		'dayNotes' => $tripDef['dayNotes'] ?? null,
	], static fn (mixed $value): bool => $value !== null);
	$created = $api->send('POST', 'trips', $payload);
	$tripId = $created['id'];
	say("Created trip {$tripDef['name']}");

	if (isset($tripDef['folder'])) {
		seedPhotoTrip($api, $files, $tripId, $tripDef, $placeIds);
	} else {
		seedPlannedTrip($api, $tripId, $tripDef);
	}
	return $tripId;
}

/**
 * Uploads geotagged Commons JPEGs for a demo trip, imports the folder, names stops and links places.
 *
 * @param array<string, mixed> $tripDef
 * @param array<string, string> $placeIds
 */
function seedPhotoTrip(TripbookApi $api, NextcloudFiles $files, string $tripId, array $tripDef, array $placeIds): void {
	$folderPath = DEMO_TRIPS_FOLDER . '/' . $tripDef['folder'];
	$files->ensureFolder($folderPath);

	foreach ($tripDef['stops'] as $stopDef) {
		foreach ($stopDef['photos'] as $index => $photoDef) {
			try {
				$raw = fetchCommonsJpeg($photoDef['commonsFile']);
				say("Downloaded Commons photo {$photoDef['commonsFile']} for {$stopDef['name']}");
			} catch (RuntimeException $e) {
				say("No Commons photo for {$stopDef['name']} ({$e->getMessage()}): using JPEG fallback");
				$raw = fallbackJpeg(hueOf($stopDef['name'], $index * 40));
			}
			$tagged = injectExif($raw, $photoDef['takenAt'], $stopDef['latitude'], $stopDef['longitude']);
			$files->uploadFile("$folderPath/{$photoDef['file']}", $tagged);
		}
	}

	$folderId = $files->fileId($folderPath);
	$imported = $api->send('POST', "trips/$tripId/photos", ['folderId' => $folderId]);
	say("Imported {$imported['added']} photos into {$tripDef['name']}");

	$details = $api->send('GET', "trips/$tripId");
	$stops = orderedStopsOf($details);
	foreach ($tripDef['stops'] as $index => $stopDef) {
		$stop = $stops[$index] ?? null;
		if ($stop === null) {
			continue;
		}
		$update = array_filter([
			'name' => $stopDef['name'],
			'note' => $stopDef['note'] ?? null,
		], static fn (mixed $value): bool => $value !== null);
		$api->send('PUT', "stops/{$stop['id']}", $update, null, (int)$stop['version']);
		if (isset($stopDef['place'], $placeIds[$stopDef['place']])) {
			$api->send('POST', "stops/{$stop['id']}/place", ['placeId' => $placeIds[$stopDef['place']]]);
		}
	}

	$firstPhotoId = $details['photos'][0]['id'] ?? null;
	if (is_string($firstPhotoId) && ($details['coverPhotoId'] ?? null) === null) {
		$current = $api->send('GET', "trips/$tripId");
		$api->send('PUT', "trips/$tripId", ['coverPhotoId' => $firstPhotoId], null, (int)$current['version']);
	}
}

/**
 * Returns the trip's stops ordered by their earliest photo's capture timestamp.
 *
 * @param array<string, mixed> $details
 * @return list<array<string, mixed>>
 */
function orderedStopsOf(array $details): array {
	$firstTaken = [];
	foreach ($details['photos'] as $photo) {
		$sid = $photo['stopId'] ?? null;
		if (is_string($sid) && !isset($firstTaken[$sid])) {
			$firstTaken[$sid] = $photo['takenAt'] ?? '';
		}
	}
	$stops = $details['stops'];
	usort(
		$stops,
		static fn (array $a, array $b): int => ($firstTaken[$a['id']] ?? '') <=> ($firstTaken[$b['id']] ?? ''),
	);
	return $stops;
}

/**
 * Adds located stops (without photos) to a planned demo trip.
 *
 * @param array<string, mixed> $tripDef
 */
function seedPlannedTrip(TripbookApi $api, string $tripId, array $tripDef): void {
	foreach ($tripDef['stops'] as $index => $stopDef) {
		$api->send('POST', "trips/$tripId/stops", array_filter([
			'name' => $stopDef['name'],
			'date' => $stopDef['date'] ?? null,
			'latitude' => $stopDef['latitude'],
			'longitude' => $stopDef['longitude'],
			'note' => $stopDef['note'] ?? null,
			'position' => $index,
		], static fn (mixed $value): bool => $value !== null));
	}
	say('Added ' . count($tripDef['stops']) . " planned stops to {$tripDef['name']}");
}

function ensureTripShare(TripbookApi $api, string $tripId, string $tripName): void {
	$share = $api->send('GET', "trips/$tripId/share");
	if ($share === null) {
		$created = $api->send('POST', "trips/$tripId/share", [
			'showMap' => true,
			'showFigures' => true,
			'showDays' => true,
			'showNotes' => true,
			'showPhotos' => true,
		]);
		say("Shared trip $tripName ({$created['url']})");
	}
}

/** @return array{string, string}|null user and password; null when they are needed and not given */
function accountFor(string $url): ?array {
	[$user, $password] = [getenv('NC_USER'), getenv('NC_PASS')];
	if (is_string($user) && $user !== '' && is_string($password) && $password !== '') {
		return [$user, $password];
	}
	return in_array(parse_url($url, PHP_URL_HOST), LOCAL_HOSTS, true) ? DEV_ACCOUNT : null;
}

function main(array $arguments): int {
	if (count($arguments) !== 2) {
		fwrite(STDERR, "Usage: php scripts/seed-demo.php <nextcloud-url>\n");
		return 1;
	}
	$account = accountFor($arguments[1]);
	if ($account === null) {
		fwrite(STDERR, "Set NC_USER and NC_PASS: only a server on this machine is tried with the development account\n");
		return 1;
	}
	$api = new TripbookApi($arguments[1], ...$account);
	$files = new NextcloudFiles($arguments[1], ...$account);

	$collectionIds = ensureCollections($api);
	$placeIds = idsByName($api->send('GET', 'places') ?? []);
	foreach (DEMO_PLACES as $place) {
		$placeId = ensurePlace($api, $place, $placeIds);
		$placeIds[$place['name']] = $placeId;
		ensurePhotos($api, $placeId, $place);
		ensureMembership($api, $placeId, $collectionIds[$place['collection']]);
	}
	ensureHome($api);
	ensureTrips($api, $files, $placeIds);
	say('Done: ' . count(DEMO_PLACES) . ' places in ' . count(DEMO_COLLECTIONS) . ' collections, and ' . count(DEMO_TRIPS) . ' trips');
	return 0;
}

exit(main($argv));
