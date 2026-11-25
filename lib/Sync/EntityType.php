<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Viajes contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Viajes\Sync;

/** Syncable entity types, as named in the API (Mutation::$type). */
enum EntityType: string {
	case Place = 'place';
	case Collection = 'collection';
	case Membership = 'membership';
	case Photo = 'photo';
}
