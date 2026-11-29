<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

use OCP\Collaboration\Reference\IReferenceManager;

/**
 * Makes the link previews of a place be built again. Nextcloud caches a resolved preview for
 * an hour, so whatever a preview shows (name, cover, drive time, whether the place exists)
 * must call this when it changes.
 */
final class PlaceReferenceCache {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly IReferenceManager $references,
	) {
	}

	/** Drops the previews of the place for every user and link form (the provider's cache prefix is the place id). */
	public function invalidate(string $placeId): void {
		$this->references->invalidateCache($placeId);
	}
}
