<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

use OCA\Tripbook\Db\TripRepository;
use OCA\Tripbook\Db\TripShare;
use OCA\Tripbook\Db\TripShareRepository;
use OCA\Tripbook\Exception\NotFound;
use OCA\Tripbook\ResponseDefinitions;
use OCP\IURLGenerator;

/**
 * Manages revocable public share links for a user's trips.
 *
 * @psalm-import-type TripbookTripShare from ResponseDefinitions
 */
final class TripShares {
	private const int TOKEN_BYTES = 16;

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly TripRepository $trips,
		private readonly TripShareRepository $shares,
		private readonly IURLGenerator $urlGenerator,
	) {
	}

	/**
	 * @return ?TripbookTripShare null when the trip is not currently shared
	 * @throws NotFound unknown, deleted or other user's trip
	 */
	public function of(string $userId, string $tripId): ?array {
		$this->requireLiveTrip($userId, $tripId);
		$share = $this->shares->findOwned($userId, $tripId);
		return $share === null ? null : $this->toArray($share);
	}

	/**
	 * Creates a share link for the trip, or updates the existing link's options if already shared.
	 *
	 * @param array{showMap?: bool, showFigures?: bool, showDays?: bool, showNotes?: bool, showPhotos?: bool} $options
	 * @return TripbookTripShare
	 * @throws NotFound unknown, deleted or other user's trip
	 */
	public function create(string $userId, string $tripId, array $options = []): array {
		$this->requireLiveTrip($userId, $tripId);
		$existing = $this->shares->findOwned($userId, $tripId);
		if ($existing !== null) {
			return $this->apply($existing, $options, false);
		}
		$now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
		$share = new TripShare();
		$share->tripId = $tripId;
		$share->userId = $userId;
		$share->token = bin2hex(random_bytes(self::TOKEN_BYTES));
		$share->showMap = $options['showMap'] ?? true;
		$share->showFigures = $options['showFigures'] ?? true;
		$share->showDays = $options['showDays'] ?? true;
		$share->showNotes = $options['showNotes'] ?? false;
		$share->showPhotos = $options['showPhotos'] ?? true;
		$share->createdAt = $now;
		$share->updatedAt = $now;
		$this->shares->insert($share);
		return $this->toArray($share);
	}

	/**
	 * Updates visibility toggles and/or regenerates the share token.
	 *
	 * @param array{showMap?: bool, showFigures?: bool, showDays?: bool, showNotes?: bool, showPhotos?: bool} $options
	 * @return TripbookTripShare
	 * @throws NotFound trip does not exist or is not shared
	 */
	public function update(string $userId, string $tripId, array $options = [], bool $regenerate = false): array {
		$this->requireLiveTrip($userId, $tripId);
		$share = $this->shares->findOwned($userId, $tripId);
		if ($share === null) {
			throw new NotFound('Trip is not shared');
		}
		return $this->apply($share, $options, $regenerate);
	}

	/**
	 * Revokes the public share link of a trip (idempotent if already unshared).
	 *
	 * @throws NotFound unknown, deleted or other user's trip
	 */
	public function revoke(string $userId, string $tripId): void {
		$this->requireLiveTrip($userId, $tripId);
		$this->shares->deleteByTrip($userId, $tripId);
	}

	/**
	 * @param array{showMap?: bool, showFigures?: bool, showDays?: bool, showNotes?: bool, showPhotos?: bool} $options
	 * @return TripbookTripShare
	 */
	private function apply(TripShare $share, array $options, bool $regenerate): array {
		if (isset($options['showMap'])) {
			$share->showMap = $options['showMap'];
		}
		if (isset($options['showFigures'])) {
			$share->showFigures = $options['showFigures'];
		}
		if (isset($options['showDays'])) {
			$share->showDays = $options['showDays'];
		}
		if (isset($options['showNotes'])) {
			$share->showNotes = $options['showNotes'];
		}
		if (isset($options['showPhotos'])) {
			$share->showPhotos = $options['showPhotos'];
		}
		if ($regenerate) {
			$share->token = bin2hex(random_bytes(self::TOKEN_BYTES));
		}
		$share->updatedAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
		$this->shares->update($share);
		return $this->toArray($share);
	}

	/** @throws NotFound */
	private function requireLiveTrip(string $userId, string $tripId): void {
		$trip = $this->trips->findOwned($userId, $tripId);
		if ($trip === null || $trip->deleted) {
			throw new NotFound('Trip not found');
		}
	}

	/** @return TripbookTripShare */
	private function toArray(TripShare $share): array {
		return [
			'tripId' => $share->tripId,
			'token' => $share->token,
			'url' => $this->urlGenerator->linkToRouteAbsolute('tripbook.publictrip.show', ['token' => $share->token]),
			'showMap' => $share->showMap,
			'showFigures' => $share->showFigures,
			'showDays' => $share->showDays,
			'showNotes' => $share->showNotes,
			'showPhotos' => $share->showPhotos,
			'createdAt' => $share->createdAt->setTimezone(new \DateTimeZone('UTC'))->format(\DateTimeInterface::ATOM),
			'updatedAt' => $share->updatedAt->setTimezone(new \DateTimeZone('UTC'))->format(\DateTimeInterface::ATOM),
		];
	}
}
