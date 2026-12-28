<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Db;

/**
 * @template-extends SyncRepository<ChecklistTemplate>
 */
final class ChecklistTemplateRepository extends SyncRepository {
	public const string entityClass = ChecklistTemplate::class;

	/** @return list<ChecklistTemplate> */
	public function findAllLiveSorted(string $userId): array {
		$templates = $this->findAllLive($userId);
		usort($templates, static fn (ChecklistTemplate $a, ChecklistTemplate $b): int => [mb_strtolower($a->name), $a->id] <=> [mb_strtolower($b->name), $b->id]);
		return $templates;
	}
}
