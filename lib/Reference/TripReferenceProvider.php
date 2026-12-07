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
 * Previews of the user's own trips for links to them, and the Smart Picker's way to link one
 * (backed by TripSearchProvider).
 */
final class TripReferenceProvider extends ADiscoverableReferenceProvider implements ISearchableReferenceProvider {
	private const int ORDER = 21;

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly IL10N $l10n,
		private readonly IUserSession $userSession,
		private readonly TripReferences $references,
		private readonly PlaceLinks $links,
	) {
	}

	#[\Override]
	public function getId(): string {
		return Application::APP_ID . '-trip';
	}

	#[\Override]
	public function getTitle(): string {
		return $this->l10n->t('Tripbook trips');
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
		return [Application::APP_ID . '_trips'];
	}

	#[\Override]
	public function matchReference(string $referenceText): bool {
		return $this->links->tripIdIn($referenceText) !== null;
	}

	#[\Override]
	public function resolveReference(string $referenceText): ?IReference {
		$tripId = $this->links->tripIdIn($referenceText);
		$userId = $this->userSession->getUser()?->getUID();
		if ($tripId === null || $userId === null) {
			return null;
		}
		return $this->references->build($userId, $tripId, $referenceText);
	}

	#[\Override]
	public function getCachePrefix(string $referenceId): string {
		return $this->links->tripIdIn($referenceId) ?? $referenceId;
	}

	#[\Override]
	public function getCacheKey(string $referenceId): ?string {
		return $this->userSession->getUser()?->getUID() ?? '';
	}
}
