<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Reference;

use OCA\Tripbook\Db\Place;
use OCA\Tripbook\Db\PlaceRepository;
use OCA\Tripbook\Db\Travel;
use OCA\Tripbook\Db\TravelRepository;
use OCA\Tripbook\Service\CategoryLabels;
use OCA\Tripbook\Service\DriveTime;
use OCA\Tripbook\Service\PlaceLinks;
use OCP\Collaboration\Reference\IReference;
use OCP\Collaboration\Reference\Reference;

/**
 * The preview of a place for a link to it: plain fields for clients that only know Open Graph
 * previews, and the rich object that the Tripbook reference widget draws its card from.
 */
final class PlaceReferences {
	/** The type of the rich object; the front end registers its widget under the same name. */
	public const string RICH_OBJECT_TYPE = 'tripbook_place';
	private const string DESCRIPTION_SEPARATOR = ' · ';

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly PlaceRepository $places,
		private readonly TravelRepository $travel,
		private readonly PlaceLinks $links,
		private readonly CategoryLabels $categories,
		private readonly DriveTime $driveTime,
	) {
	}

	/** The preview of the user's live place; null for a place that is deleted, unknown or someone else's. */
	public function forPlace(string $userId, string $placeId, string $referenceText): ?IReference {
		$place = $this->places->findOwned($userId, $placeId);
		if ($place === null || $place->deleted) {
			return null;
		}

		$url = $this->links->place($place->id);
		$coverUrl = $this->links->coverPreviews($userId, [$place])[$place->id] ?? null;
		$driveTime = $this->driveTimeText($userId, $place);
		$categoryLabel = $this->categories->name($place->category);

		$reference = new Reference($referenceText);
		$reference->setTitle($place->name);
		$reference->setDescription(implode(self::DESCRIPTION_SEPARATOR, array_filter([$place->locationText, $categoryLabel, $driveTime])));
		$reference->setImageUrl($coverUrl);
		$reference->setUrl($url);
		$reference->setRichObject(self::RICH_OBJECT_TYPE, [
			'id' => $place->id,
			'name' => $place->name,
			'locationText' => $place->locationText,
			'category' => $place->category,
			'categoryLabel' => $categoryLabel,
			'status' => $place->status,
			'rating' => $place->rating,
			'coverUrl' => $coverUrl,
			'driveTime' => $driveTime,
			'url' => $url,
		]);
		return $reference;
	}

	private function driveTimeText(string $userId, Place $place): ?string {
		$travel = $this->travel->findByPlaceIds($userId, [$place->id])[$place->id] ?? null;
		if ($travel === null || $travel->status !== Travel::OK || $travel->durationS === null) {
			return null;
		}
		return $this->driveTime->format($travel->durationS);
	}
}
