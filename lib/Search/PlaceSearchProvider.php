<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Search;

use OCA\Tripbook\AppInfo\Application;
use OCA\Tripbook\Service\PlaceSearch;
use OCP\IL10N;
use OCP\IUser;
use OCP\Search\IProvider;
use OCP\Search\ISearchQuery;
use OCP\Search\SearchResult;

/**
 * The user's places in Nextcloud's unified search. The cursor is the offset of the next page.
 */
final class PlaceSearchProvider implements IProvider {
	private const int ORDER_IN_APP = -1;
	private const int ORDER_ELSEWHERE = 50;

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly IL10N $l10n,
		private readonly PlaceSearch $search,
		private readonly PlaceSearchEntryFactory $entries,
	) {
	}

	#[\Override]
	public function getId(): string {
		return Application::APP_ID;
	}

	#[\Override]
	public function getName(): string {
		return $this->l10n->t('Tripbook');
	}

	#[\Override]
	public function getOrder(string $route, array $routeParameters): ?int {
		return str_starts_with($route, Application::APP_ID . '.') ? self::ORDER_IN_APP : self::ORDER_ELSEWHERE;
	}

	#[\Override]
	public function search(IUser $user, ISearchQuery $query): SearchResult {
		$offset = max(0, (int)$query->getCursor());
		$page = $this->search->find($user->getUID(), $query->getTerm(), $query->getLimit(), $offset);
		$entries = $this->entries->entries($user->getUID(), $page->places);
		return $page->hasMore
			? SearchResult::paginated($this->getName(), $entries, $offset + count($entries))
			: SearchResult::complete($this->getName(), $entries);
	}
}
