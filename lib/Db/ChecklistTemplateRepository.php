<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Db;

use OCP\AppFramework\Db\DoesNotExistException;

/**
 * @template-extends AssignedIdRepository<ChecklistTemplate>
 */
final class ChecklistTemplateRepository extends AssignedIdRepository {
	public const string entityClass = ChecklistTemplate::class;

	/** @return list<ChecklistTemplate> */
	public function findAllOwned(string $userId): array {
		$templates = iterator_to_array($this->findBy(['userId' => $userId]), false);
		usort($templates, static fn (ChecklistTemplate $a, ChecklistTemplate $b): int => [mb_strtolower($a->name), $a->id] <=> [mb_strtolower($b->name), $b->id]);
		return $templates;
	}

	public function findOwned(string $userId, string $templateId): ?ChecklistTemplate {
		try {
			return $this->findOneBy(['id' => $templateId, 'userId' => $userId]);
		} catch (DoesNotExistException) {
			return null;
		}
	}
}
