/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Membership } from '../api/types.ts'

export interface MembershipChanges {
	/** Collection ids the place joins. */
	join: string[]
	/** Memberships to delete. */
	leave: Membership[]
}

/** What turns the `current` memberships of a place into the `selected` collection ids. */
export function membershipChanges(current: Membership[], selected: string[]): MembershipChanges {
	const joined = new Set(current.map((membership) => membership.collectionId))
	return {
		join: selected.filter((collectionId) => !joined.has(collectionId)),
		leave: current.filter((membership) => !selected.includes(membership.collectionId)),
	}
}
