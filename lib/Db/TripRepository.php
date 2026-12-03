<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Db;

/**
 * @template-extends SyncRepository<Trip>
 */
final class TripRepository extends SyncRepository {
	public const string entityClass = Trip::class;
}
