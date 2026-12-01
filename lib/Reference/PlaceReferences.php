<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Reference;

use OCA\Tripbook\Db\PlaceRepository;
use OCA\Tripbook\Db\TravelRepository;
use OCA\Tripbook\Service\CategoryLabels;
use OCA\Tripbook\Service\DriveTime;
use OCA\Tripbook\Service\PlaceCovers;
use OCA\Tripbook\Service\PlaceLinks;
use OCA\Tripbook\Service\PlaceSummary;
use OCP\Collaboration\Reference\IReference;
use OCP\Collaboration\Reference\Reference;

/**
 * The preview of a place for a link to it: plain fields (title, description, image) that clients
 * without the Tripbook widget show, and the rich object the widget draws its card from.
 */
final class PlaceReferences {
	/** The type of the rich object; the front end registers its widget under the same name. */
	public const string RICH_OBJECT_TYPE = 'tripbook_place';

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly PlaceRepository $places,
		private readonly TravelRepository $travel,
		private readonly PlaceLinks $links,
		private readonly PlaceCovers $covers,
		private readonly PlaceSummary $summary,
		private readonly DriveTime $driveTime,
		private readonly CategoryLabels $categories,
	) {
	}

	/** The preview of the user's live place; null for a place that is deleted, unknown or someone else's. */
	public function build(string $userId, string $placeId, string $referenceText): ?IReference {
		$place = $this->places->findOwned($userId, $placeId);
		if ($place === null || $place->deleted) {
			return null;
		}

		$url = $this->links->place($place->id);
		$coverUrl = $this->covers->previews($userId, [$place])[$place->id] ?? null;
		$travel = $this->travel->findByPlaceIds($userId, [$place->id])[$place->id] ?? null;
		$driveTime = $this->driveTime->ofTravel($travel?->status, $travel?->durationS);
		// The widget is drawn in other apps, without the user's categories at hand.
		$customCategory = $this->categories->custom($userId, $place->category);

		$reference = new Reference($referenceText);
		$reference->setTitle($place->name);
		$reference->setDescription($this->summary->line($place, $driveTime));
		$reference->setImageUrl($coverUrl);
		$reference->setUrl($url);
		$reference->setRichObject(self::RICH_OBJECT_TYPE, [
			'name' => $place->name,
			'locationText' => $place->locationText,
			'category' => $place->category,
			'customCategory' => $customCategory === null ? null : ['name' => $customCategory->name, 'icon' => $customCategory->icon, 'color' => $customCategory->color],
			'rating' => $place->rating,
			'coverUrl' => $coverUrl,
			'driveTime' => $driveTime,
			'url' => $url,
		]);
		return $reference;
	}
}
