<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Sync;

/** Syncable entity types, as named in the API (Mutation::$type). */
enum EntityType: string {
	case Place = 'place';
	case Collection = 'collection';
	case Membership = 'membership';
	case Photo = 'photo';
	case Category = 'category';
	case Trip = 'trip';
	case TripPhoto = 'tripPhoto';
	case Stop = 'stop';
	case ChecklistItem = 'checklistItem';
	case ChecklistTemplate = 'checklistTemplate';
	case Booking = 'booking';
	case Expense = 'expense';
}
