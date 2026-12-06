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
 * placeholder photos when Commons cannot be reached), three collections and, when the account
 * has none, a home. Running it again adds only what is missing.
 *
 *   php scripts/seed-demo.php http://localhost:8089
 *
 * The account is NC_USER / NC_PASS. Only for a server on this machine they default to
 * admin / admin, the development install of scripts/dev-setup.sh: no other server is tried
 * with a guessed password. Drive times are computed by background jobs once the home is set.
 */

require_once __DIR__ . '/demo/data.php';
require_once __DIR__ . '/demo/TripbookApi.php';
require_once __DIR__ . '/demo/commons-photo.php';
require_once __DIR__ . '/demo/placeholder-photo.php';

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

	$collectionIds = ensureCollections($api);
	$placeIds = idsByName($api->send('GET', 'places'));
	foreach (DEMO_PLACES as $place) {
		$placeId = ensurePlace($api, $place, $placeIds);
		ensurePhotos($api, $placeId, $place);
		ensureMembership($api, $placeId, $collectionIds[$place['collection']]);
	}
	ensureHome($api);
	say('Done: ' . count(DEMO_PLACES) . ' places in ' . count(DEMO_COLLECTIONS) . ' collections');
	return 0;
}

exit(main($argv));
