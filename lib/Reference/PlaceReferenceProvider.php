<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Reference;

use OCA\Tripbook\AppInfo\Application;
use OCA\Tripbook\Service\PlaceLinks;
use OCP\Collaboration\Reference\ADiscoverableReferenceProvider;
use OCP\Collaboration\Reference\IReference;
use OCP\Collaboration\Reference\ISearchableReferenceProvider;
use OCP\IL10N;
use OCP\IUserSession;

/**
 * Previews of the user's own places for links to them, and the Smart Picker's way to link one
 * (by the unified search provider of the app).
 */
final class PlaceReferenceProvider extends ADiscoverableReferenceProvider implements ISearchableReferenceProvider {
	private const int ORDER = 20;

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly IL10N $l10n,
		private readonly IUserSession $userSession,
		private readonly PlaceUrls $urls,
		private readonly PlaceReferences $references,
		private readonly PlaceLinks $links,
	) {
	}

	#[\Override]
	public function getId(): string {
		return Application::APP_ID . '-place';
	}

	#[\Override]
	public function getTitle(): string {
		return $this->l10n->t('Tripbook places');
	}

	#[\Override]
	public function getOrder(): int {
		return self::ORDER;
	}

	#[\Override]
	public function getIconUrl(): string {
		return $this->links->appIcon();
	}

	#[\Override]
	public function getSupportedSearchProviderIds(): array {
		return [Application::APP_ID];
	}

	#[\Override]
	public function matchReference(string $referenceText): bool {
		return $this->urls->placeId($referenceText) !== null;
	}

	#[\Override]
	public function resolveReference(string $referenceText): ?IReference {
		$placeId = $this->urls->placeId($referenceText);
		$userId = $this->userSession->getUser()?->getUID();
		if ($placeId === null || $userId === null) {
			return null;
		}
		return $this->references->forPlace($userId, $placeId, $referenceText);
	}

	/** The place id, so that PlaceReferenceCache can drop every cached preview of a place (all users, all link forms) when it changes. */
	#[\Override]
	public function getCachePrefix(string $referenceId): string {
		return $this->urls->placeId($referenceId) ?? $referenceId;
	}

	/** A preview shows what the user may see, so nobody shares another user's. */
	#[\Override]
	public function getCacheKey(string $referenceId): ?string {
		return $this->userSession->getUser()?->getUID() ?? '';
	}
}
