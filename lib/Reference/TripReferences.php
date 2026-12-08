<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Reference;

use OCA\Tripbook\Db\StopRepository;
use OCA\Tripbook\Db\TripPhoto;
use OCA\Tripbook\Db\TripPhotoRepository;
use OCA\Tripbook\Db\TripRepository;
use OCA\Tripbook\Service\PlaceLinks;
use OCA\Tripbook\Service\TripSummary;
use OCP\Collaboration\Reference\IReference;
use OCP\Collaboration\Reference\Reference;

/**
 * The preview of a trip for a link to it: plain fields (title, description, image) for clients
 * without the Tripbook widget, and the rich object the widget draws its card from.
 */
final class TripReferences {
	/** The type of the rich object; the front end registers its widget under the same name. */
	public const string RICH_OBJECT_TYPE = 'tripbook_trip';

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly TripRepository $trips,
		private readonly StopRepository $stops,
		private readonly TripPhotoRepository $photos,
		private readonly PlaceLinks $links,
		private readonly TripSummary $summary,
	) {
	}

	/** The preview of the user's live trip; null for a trip that is deleted, unknown or someone else's. */
	public function build(string $userId, string $tripId, string $referenceText): ?IReference {
		$trip = $this->trips->findOwned($userId, $tripId);
		if ($trip === null || $trip->deleted) {
			return null;
		}

		$stops = $this->stops->findLiveByTrip($userId, $tripId);
		$visiblePhotos = array_values(array_filter(
			$this->photos->findLiveByTrip($userId, $tripId),
			static fn (TripPhoto $photo): bool => !$photo->hidden,
		));

		$url = $this->links->trip($trip->id);
		$coverId = TripSummary::coverPhotoId($trip, $visiblePhotos);
		$coverUrl = $coverId === null ? null : $this->links->tripPhotoPreview($coverId);
		$dateRange = $this->summary->dateRange($trip, $visiblePhotos, $stops);
		$stopCount = count($stops);
		$photoCount = count($visiblePhotos);
		$planned = $photoCount === 0;

		$reference = new Reference($referenceText);
		$reference->setTitle($trip->name);
		$reference->setDescription($this->summary->line($dateRange, $stopCount, $photoCount, $planned));
		$reference->setImageUrl($coverUrl);
		$reference->setUrl($url);
		$reference->setRichObject(self::RICH_OBJECT_TYPE, [
			'name' => $trip->name,
			'dateRange' => $dateRange,
			'stopCount' => $stopCount,
			'photoCount' => $photoCount,
			'planned' => $planned,
			'coverUrl' => $coverUrl,
			'url' => $url,
		]);
		return $reference;
	}
}
