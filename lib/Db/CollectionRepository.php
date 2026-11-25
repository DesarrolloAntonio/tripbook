<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Viajes contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Viajes\Db;

/**
 * @template-extends SyncRepository<Collection>
 *
 * @psalm-suppress UnusedClass used by later tasks
 */
final class CollectionRepository extends SyncRepository {
	public const string entityClass = Collection::class;
}
