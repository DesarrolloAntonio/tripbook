<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Sync;

use OCA\Tripbook\Db\ChecklistTemplateRepository;
use OCA\Tripbook\Db\SyncEntity;

/**
 * Limits each user to MAX_TEMPLATES_PER_USER live checklist templates.
 */
final class ChecklistTemplateGuard implements MutationGuard {
	public const int MAX_TEMPLATES_PER_USER = 50;

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly ChecklistTemplateRepository $templates,
	) {
	}

	#[\Override]
	public function check(string $userId, string $id, array $fields, ?SyncEntity $current): ?ApplyResult {
		if ($current !== null) {
			return null;
		}
		if ($this->templates->countLive($userId) >= self::MAX_TEMPLATES_PER_USER) {
			return ApplyResult::invalid(['name' => 'cannot have more than ' . self::MAX_TEMPLATES_PER_USER . ' templates']);
		}
		return null;
	}
}
