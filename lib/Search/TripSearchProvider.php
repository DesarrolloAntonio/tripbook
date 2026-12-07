<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Search;

use OCA\Tripbook\AppInfo\Application;
use OCA\Tripbook\Db\StopRepository;
use OCA\Tripbook\Db\Trip;
use OCA\Tripbook\Db\TripPhotoRepository;
use OCA\Tripbook\Db\TripRepository;
use OCA\Tripbook\Service\PlaceLinks;
use OCA\Tripbook\Service\SearchText;
use OCP\IL10N;
use OCP\IUser;
use OCP\Search\IProvider;
use OCP\Search\ISearchQuery;
use OCP\Search\SearchResult;
use OCP\Search\SearchResultEntry;

/**
 * The user's trips in Nextcloud's unified search (matching trip name, notes, and stop names).
 * The cursor is the offset of the next page.
 */
final class TripSearchProvider implements IProvider {
	private const int ORDER_IN_APP = 0;
	private const int ORDER_ELSEWHERE = 51;

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly IL10N $l10n,
		private readonly TripRepository $trips,
		private readonly StopRepository $stops,
		private readonly TripPhotoRepository $photos,
		private readonly PlaceLinks $links,
	) {
	}

	#[\Override]
	public function getId(): string {
		return Application::APP_ID . '_trips';
	}

	#[\Override]
	public function getName(): string {
		return $this->l10n->t('Tripbook trips');
	}

	#[\Override]
	public function getOrder(string $route, array $routeParameters): ?int {
		return str_starts_with($route, Application::APP_ID . '.') ? self::ORDER_IN_APP : self::ORDER_ELSEWHERE;
	}

	#[\Override]
	public function search(IUser $user, ISearchQuery $query): SearchResult {
		$term = trim($query->getTerm());
		if ($term === '') {
			return SearchResult::complete($this->getName(), []);
		}
		$userId = $user->getUID();
		$offset = max(0, (int)$query->getCursor());
		$limit = max(1, $query->getLimit());

		$liveTrips = array_reverse($this->trips->findAllLive($userId));
		if ($liveTrips === []) {
			return SearchResult::complete($this->getName(), []);
		}

		$stopsByTrip = $this->stopNamesByTrip($userId);
		$matched = [];
		foreach ($liveTrips as $trip) {
			if (self::matches($trip, $stopsByTrip[$trip->id] ?? [], $term)) {
				$matched[] = $trip;
			}
		}

		$page = array_slice($matched, $offset, $limit);
		$hasMore = count($matched) > $offset + count($page);
		$entries = $this->buildEntries($userId, $page);

		return $hasMore
			? SearchResult::paginated($this->getName(), $entries, $offset + count($entries))
			: SearchResult::complete($this->getName(), $entries);
	}

	/** @return array<string, list<string>> trip id => live stop names */
	private function stopNamesByTrip(string $userId): array {
		$byTrip = [];
		foreach ($this->stops->findAllLive($userId) as $stop) {
			if ($stop->name !== null && $stop->name !== '') {
				$byTrip[$stop->tripId][] = $stop->name;
			}
		}
		return $byTrip;
	}

	/** @param list<string> $stopNames */
	private static function matches(Trip $trip, array $stopNames, string $term): bool {
		if (SearchText::mentions($trip->name, $term) || SearchText::mentions($trip->notes, $term)) {
			return true;
		}
		foreach ($stopNames as $stopName) {
			if (SearchText::mentions($stopName, $term)) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @param list<Trip> $trips
	 * @return list<SearchResultEntry>
	 */
	private function buildEntries(string $userId, array $trips): array {
		if ($trips === []) {
			return [];
		}
		$summaries = $this->photos->summaries($userId);
		$stopCounts = $this->stops->countsByTrip($userId);
		$icon = $this->links->appIcon();

		$entries = [];
		foreach ($trips as $trip) {
			$summary = $summaries[$trip->id] ?? ['photoCount' => 0, 'firstTakenAt' => null, 'lastTakenAt' => null, 'firstPhotoId' => null];
			$coverId = $trip->coverPhotoId ?? $summary['firstPhotoId'];
			$thumbnail = $coverId !== null ? $this->links->tripPhotoPreview($coverId) : '';
			$entries[] = new SearchResultEntry(
				$thumbnail,
				$trip->name,
				$this->subline($trip, $summary, $stopCounts[$trip->id] ?? 0),
				$this->links->trip($trip->id),
				$icon,
			);
		}
		return $entries;
	}

	/** @param array{photoCount: int, firstTakenAt: ?string, lastTakenAt: ?string, firstPhotoId: ?string} $summary */
	private function subline(Trip $trip, array $summary, int $stopCount): string {
		$parts = [];
		$start = $trip->startDate ?? ($summary['firstTakenAt'] !== null ? substr($summary['firstTakenAt'], 0, 10) : null);
		$end = $trip->endDate ?? ($summary['lastTakenAt'] !== null ? substr($summary['lastTakenAt'], 0, 10) : null);
		if ($start !== null && $end !== null) {
			$parts[] = $start === $end ? $start : ($start . ' – ' . $end);
		} elseif ($start !== null) {
			$parts[] = $start;
		} elseif ($end !== null) {
			$parts[] = $end;
		}
		if ($stopCount > 0) {
			$parts[] = $this->l10n->n('%n stop', '%n stops', $stopCount);
		}
		if ($summary['photoCount'] > 0) {
			$parts[] = $this->l10n->n('%n photo', '%n photos', $summary['photoCount']);
		} elseif ($parts === []) {
			$parts[] = $this->l10n->t('Planned');
		}
		return implode(' · ', $parts);
	}
}
