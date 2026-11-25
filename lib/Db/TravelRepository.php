<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Viajes contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Viajes\Db;

use OCP\AppFramework\ORM\Repository;

/**
 * @template-extends Repository<Travel>
 *
 * @psalm-suppress UnusedClass used by later tasks
 */
final class TravelRepository extends Repository {
	public const string entityClass = Travel::class;
}
