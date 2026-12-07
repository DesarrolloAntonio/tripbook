<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Reference;

use OCA\Tripbook\Db\StopRepository;
use OCA\Tripbook\Db\Trip;
use OCA\Tripbook\Db\TripPhoto;
use OCA\Tripbook\Db\TripPhotoRepository;
use OCA\Tripbook\Db\TripRepository;
use OCA\Tripbook\Service\PlaceLinks;
use OCP\Collaboration\Reference\IReference;
use OCP\Collaboration\Reference\Reference;
use OCP\IL10N;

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
		private readonly IL10N $l10n,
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
		$coverId = self::coverPhotoId($trip, $visiblePhotos);
		$coverUrl = $coverId === null ? null : $this->links->tripPhotoPreview($coverId);
		$dateRange = self::dateRange($trip, $visiblePhotos);
		$stopCount = count($stops);
		$photoCount = count($visiblePhotos);
		$planned = $photoCount === 0;

		$reference = new Reference($referenceText);
		$reference->setTitle($trip->name);
		$reference->setDescription($this->description($dateRange, $stopCount, $photoCount, $planned));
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

	/** @param list<TripPhoto> $visiblePhotos */
	private static function coverPhotoId(Trip $trip, array $visiblePhotos): ?string {
		if ($trip->coverPhotoId !== null) {
			foreach ($visiblePhotos as $photo) {
				if ($photo->id === $trip->coverPhotoId) {
					return $trip->coverPhotoId;
				}
			}
		}
		$first = null;
		foreach ($visiblePhotos as $photo) {
			if ($first === null || self::isEarlier($photo, $first)) {
				$first = $photo;
			}
		}
		return $first?->id;
	}

	private static function isEarlier(TripPhoto $candidate, TripPhoto $current): bool {
		if ($candidate->takenAt === $current->takenAt) {
			return $candidate->id < $current->id;
		}
		if ($candidate->takenAt === null) {
			return false;
		}
		return $current->takenAt === null || $candidate->takenAt < $current->takenAt;
	}

	/** @param list<TripPhoto> $visiblePhotos */
	private static function dateRange(Trip $trip, array $visiblePhotos): ?string {
		$dates = [];
		foreach ($visiblePhotos as $photo) {
			if ($photo->takenAt !== null) {
				$dates[] = substr($photo->takenAt, 0, 10);
			}
		}
		sort($dates);
		$start = $trip->startDate ?? ($dates[0] ?? null);
		$end = $trip->endDate ?? ($dates === [] ? null : $dates[count($dates) - 1]);
		if ($start !== null && $end !== null) {
			return $start === $end ? $start : ($start . ' – ' . $end);
		}
		return $start ?? $end;
	}

	private function description(?string $dateRange, int $stopCount, int $photoCount, bool $planned): string {
		$parts = [];
		if ($dateRange !== null) {
			$parts[] = $dateRange;
		}
		if ($stopCount > 0) {
			$parts[] = $this->l10n->n('%n stop', '%n stops', $stopCount);
		}
		if ($photoCount > 0) {
			$parts[] = $this->l10n->n('%n photo', '%n photos', $photoCount);
		} elseif ($planned && $parts === []) {
			$parts[] = $this->l10n->t('Planned');
		}
		return implode(' · ', $parts);
	}
}
