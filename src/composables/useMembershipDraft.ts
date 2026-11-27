/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Membership } from '../api/types.ts'

import { n, t } from '@nextcloud/l10n'
import { ref, shallowRef } from 'vue'
import { createMembership, deleteMembership, listMemberships } from '../api/memberships.ts'
import { membershipChanges } from '../models/membershipChanges.ts'
import { reportError } from '../reportError.ts'
import { useStatsStore } from '../stores/stats.ts'

/**
 * The collections chosen in the place form (`preselectedIds` at the start); saved as memberships
 * once the place is saved.
 */
export function useMembershipDraft(preselectedIds: string[] = []) {
	const current = shallowRef<Membership[]>([])
	const selectedIds = ref<string[]>(preselectedIds)
	/** False when the current memberships are unknown: saving a selection then would guess. */
	const editable = ref(true)

	/** Starts from the collections place `placeId` belongs to. */
	async function load(placeId: string): Promise<void> {
		try {
			current.value = await listMemberships({ placeId })
			selectedIds.value = current.value.map((membership) => membership.collectionId)
			editable.value = true
		} catch (error) {
			editable.value = false
			reportError(t('tripbook', 'Could not load the collections of the place'), error)
		}
	}

	/** Joins and leaves collections to match the selection; failures are reported together. */
	async function save(placeId: string): Promise<void> {
		if (!editable.value) {
			return
		}
		const { join, leave } = membershipChanges(current.value, selectedIds.value)
		const results = await Promise.allSettled([
			...join.map((collectionId) => createMembership(placeId, collectionId)),
			...leave.map((membership) => deleteMembership(membership.id)),
		])
		if (results.length === 0) {
			return
		}
		void useStatsStore().reload()
		const failures = results.flatMap((result) => result.status === 'rejected' ? [result.reason] : [])
		if (failures.length > 0) {
			const message = n('tripbook', 'The place was saved, but %n collection could not be changed', 'The place was saved, but %n collections could not be changed', failures.length)
			reportError(message, failures)
		}
	}

	return { selectedIds, editable, load, save }
}
