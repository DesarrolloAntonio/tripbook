<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

use OCA\Tripbook\Db\TravelRepository;
use OCA\Tripbook\Db\UserState;
use OCA\Tripbook\Db\UserStateRepository;
use OCA\Tripbook\Exception\ValidationFailed;
use OCA\Tripbook\ResponseDefinitions;
use OCA\Tripbook\Sync\AfterCommit;
use OCA\Tripbook\Sync\Validator\PlaceValidator;
use OCA\Tripbook\Sync\VersionClock;
use OCP\IDBConnection;

/**
 * Per-user settings: the home point (origin of travel times), the Files folder of photos and how
 * near a place must be to a stop of a trip to be suggested as its place.
 *
 * Settings live in the user's state row and sync like an entity: a change takes the next
 * version of the user's clock and stores it as `settings_version`, which is how pull knows
 * to send the settings again. A request that changes nothing takes no version.
 *
 * A change of the position of the home (set, moved, cleared) forgets the travel time of all the
 * user's places and queues its recalculation, after the commit. Changing the photo folder does
 * not move existing photo files; only photos uploaded afterwards go to the new folder.
 *
 * @psalm-import-type TripbookSyncSettings from ResponseDefinitions
 */
final class SettingsService {
	public const int MAX_LENGTH = 255;
	public const int MATCH_RADIUS_MIN = 50;
	public const int MATCH_RADIUS_MAX = 5000;

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly IDBConnection $connection,
		private readonly UserStateRepository $states,
		private readonly VersionClock $clock,
		private readonly AfterCommit $afterCommit,
		private readonly TravelQueue $travelQueue,
		private readonly TravelRepository $travel,
	) {
	}

	/**
	 * The user's settings; the defaults (no home, folder "Tripbook", version 0) for a user who
	 * never changed them. Reading creates nothing.
	 *
	 * @return TripbookSyncSettings
	 */
	public function get(string $userId): array {
		return self::toArray($this->states->find($userId) ?? new UserState());
	}

	/**
	 * Changes the settings present in $changes ("home": object or null, "photoFolder": string,
	 * "matchRadiusM": integer);
	 * absent keys stay as they are. Returns the settings after the change.
	 *
	 * @param array<string, mixed> $changes
	 * @return TripbookSyncSettings
	 * @throws ValidationFailed nothing is changed
	 */
	public function update(string $userId, array $changes): array {
		$valid = self::validate($changes);
		if ($valid === []) {
			return $this->get($userId);
		}

		// Like EntityWriter: take the version first (its row lock serializes this user's
		// writers), read after it, and give the version back when nothing changes.
		$mark = $this->afterCommit->mark();
		$this->connection->beginTransaction();
		try {
			$version = $this->clock->next($userId);
			$state = $this->states->getOrCreate($userId);
			$changed = false;
			$homeMoved = false;
			if (array_key_exists('home', $valid)) {
				$home = $valid['home'];
				$lat = $home['lat'] ?? null;
				$lon = $home['lon'] ?? null;
				$label = $home['label'] ?? null;
				// Only another position changes the drives; another label is just a name.
				$moved = $state->homeLat !== $lat || $state->homeLon !== $lon;
				if ($moved || $state->homeLabel !== $label) {
					[$state->homeLat, $state->homeLon, $state->homeLabel] = [$lat, $lon, $label];
					$changed = true;
					$homeMoved = $moved;
				}
			}
			if (isset($valid['photoFolder']) && $state->photoFolder !== $valid['photoFolder']) {
				$state->photoFolder = $valid['photoFolder'];
				$changed = true;
			}
			if (isset($valid['matchRadiusM']) && $state->matchRadiusM !== $valid['matchRadiusM']) {
				$state->matchRadiusM = $valid['matchRadiusM'];
				$changed = true;
			}

			if (!$changed) {
				$this->connection->rollBack();
				$this->afterCommit->discardSince($mark);
				return $this->get($userId);
			}
			$state->settingsVersion = $version;
			$this->states->update($state);
			if ($homeMoved) {
				$this->travel->markAllPending($userId, $version);
				$userId = $state->userId;
				$this->afterCommit->defer(fn () => $this->travelQueue->enqueueUser($userId));
			}
			$this->connection->commit();
		} catch (\Throwable $e) {
			if ($this->connection->inTransaction()) {
				$this->connection->rollBack();
			}
			$this->afterCommit->discardSince($mark);
			throw $e;
		}
		if (!$this->connection->inTransaction()) {
			$this->afterCommit->run();
		}
		return self::toArray($state);
	}

	/**
	 * @param array<string, mixed> $changes
	 * @return array{home?: array{lat?: float, lon?: float, label?: ?string}, photoFolder?: string, matchRadiusM?: int}
	 *                                                                                                                  home is [] for "no home"
	 * @throws ValidationFailed
	 */
	private static function validate(array $changes): array {
		$errors = [];
		$valid = [];
		/** @var mixed $value */
		foreach ($changes as $key => $value) {
			if ($key === 'version') {
				continue; // read-only, so that a GET response can be sent back
			}
			if ($key === 'home') {
				$valid['home'] = self::home($value, $errors);
			} elseif ($key === 'photoFolder') {
				$folder = self::photoFolder($value, $errors);
				if ($folder !== null) {
					$valid['photoFolder'] = $folder;
				}
			} elseif ($key === 'matchRadiusM') {
				$radius = self::matchRadius($value, $errors);
				if ($radius !== null) {
					$valid['matchRadiusM'] = $radius;
				}
			} else {
				$errors[$key] = 'unknown setting';
			}
		}
		if ($errors !== []) {
			throw new ValidationFailed($errors);
		}
		return $valid;
	}

	/**
	 * @param array<string, string> $errors
	 * @param-out array<string, string> $errors
	 * @return array{lat?: float, lon?: float, label?: ?string} [] for null
	 */
	private static function home(mixed $value, array &$errors): array {
		if ($value === null) {
			return [];
		}
		if (!is_array($value) || ($value !== [] && array_is_list($value))) {
			$errors['home'] = 'must be an object {lat, lon, label} or null';
			return [];
		}
		/** @var array<array-key, mixed> $value */
		foreach (array_diff(array_keys($value), ['lat', 'lon', 'label']) as $key) {
			$errors['home.' . $key] = 'unknown field';
		}

		$home = [];
		foreach (['lat' => 90, 'lon' => 180] as $name => $limit) {
			/** @var mixed $coordinate */
			$coordinate = $value[$name] ?? null;
			if ((!is_int($coordinate) && !is_float($coordinate)) || !is_finite((float)$coordinate) || abs((float)$coordinate) > $limit) {
				$errors['home.' . $name] = 'must be a number between -' . $limit . ' and ' . $limit;
			} else {
				// Same precision as place coordinates, so an unchanged home compares equal.
				$home[$name] = round((float)$coordinate, PlaceValidator::COORDINATE_DECIMALS);
			}
		}
		/** @var mixed $label */
		$label = $value['label'] ?? null;
		if ($label !== null && (!is_string($label) || !mb_check_encoding($label, 'UTF-8') || mb_strlen($label) > self::MAX_LENGTH)) {
			$errors['home.label'] = 'must be null or a string of at most ' . self::MAX_LENGTH . ' characters';
		}
		$home['label'] = is_string($label) ? $label : null;
		return $home;
	}

	/**
	 * A path relative to the user's Files root: segments separated by "/", none empty, "." or "..".
	 *
	 * @param array<string, string> $errors
	 * @param-out array<string, string> $errors
	 */
	private static function photoFolder(mixed $value, array &$errors): ?string {
		$rule = 'must be a relative folder path of at most ' . self::MAX_LENGTH . ' characters, without empty, "." or ".." segments';
		if (!is_string($value) || !mb_check_encoding($value, 'UTF-8') || $value === '' || mb_strlen($value) > self::MAX_LENGTH
			|| preg_match('/[\x00-\x1f\\\\]/', $value) === 1) {
			$errors['photoFolder'] = $rule;
			return null;
		}
		foreach (explode('/', $value) as $segment) {
			if ($segment === '' || $segment === '.' || $segment === '..') {
				$errors['photoFolder'] = $rule;
				return null;
			}
		}
		return $value;
	}

	/**
	 * @param array<string, string> $errors
	 * @param-out array<string, string> $errors
	 */
	private static function matchRadius(mixed $value, array &$errors): ?int {
		if (!is_int($value) || $value < self::MATCH_RADIUS_MIN || $value > self::MATCH_RADIUS_MAX) {
			$errors['matchRadiusM'] = 'must be an integer between ' . self::MATCH_RADIUS_MIN . ' and ' . self::MATCH_RADIUS_MAX;
			return null;
		}
		return $value;
	}

	/**
	 * The settings as clients get them, from REST and in pulls.
	 *
	 * @return TripbookSyncSettings
	 */
	public static function toArray(UserState $state): array {
		$home = $state->hasHome()
			? ['lat' => $state->homeLat, 'lon' => $state->homeLon, 'label' => $state->homeLabel]
			: null;
		return ['home' => $home, 'photoFolder' => $state->photoFolder, 'matchRadiusM' => $state->matchRadiusM, 'version' => $state->settingsVersion];
	}
}
