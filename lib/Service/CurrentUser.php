<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

use OCP\IUserSession;

/**
 * The user a request of the app is made for. Every route is #[NoAdminRequired] without
 * #[PublicPage], so the framework only calls the app for a logged-in user.
 */
final class CurrentUser {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly IUserSession $userSession,
	) {
	}

	public function id(): string {
		$user = $this->userSession->getUser();
		if ($user === null) {
			throw new \LogicException('No user in session');
		}
		return $user->getUID();
	}
}
