/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Membership } from '../api/types.ts'

import { defineStore } from 'pinia'
import { createMembership, deleteMembership } from '../api/memberships.ts'
import { usePlacesStore } from './places.ts'
import { useStatsStore } from './stats.ts'

/**
 * Every write of memberships: putting places into collections and taking them out. Afterwards
 * the navigation counters are refreshed, and a place taken out of the collection being viewed
 * leaves its list.
 */
export const useMembershipsStore = defineStore('memberships', () => {
	async function join(placeId: string, collectionId: string): Promise<Membership> {
		const created = await createMembership(placeId, collectionId)
		afterWrite([])
		return created
	}

	async function leave(membership: Membership): Promise<void> {
		await deleteMembership(membership.id)
		afterWrite([membership])
	}

	/** Joins and leaves the collections together; returns the errors of the changes that failed. */
	async function change(placeId: string, joining: string[], leaving: Membership[]): Promise<unknown[]> {
		const [joinResults, leaveResults] = await Promise.all([
			Promise.allSettled(joining.map((collectionId) => createMembership(placeId, collectionId))),
			Promise.allSettled(leaving.map((membership) => deleteMembership(membership.id))),
		])
		const results = [...joinResults, ...leaveResults]
		if (results.some((result) => result.status === 'fulfilled')) {
			afterWrite(leaving.filter((_, index) => leaveResults[index]?.status === 'fulfilled'))
		}
		return results.flatMap((result) => result.status === 'rejected' ? [result.reason] : [])
	}

	function afterWrite(left: Membership[]): void {
		void useStatsStore().reload()
		const places = usePlacesStore()
		for (const membership of left) {
			places.dropFromCollection(membership.placeId, membership.collectionId)
		}
	}

	return { join, leave, change }
})
