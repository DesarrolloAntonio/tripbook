/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Ref } from 'vue'
import type { Membership } from '../api/types.ts'

import { t } from '@nextcloud/l10n'
import { computed, ref, watch } from 'vue'
import { createMembership, deleteMembership, listMemberships } from '../api/memberships.ts'
import { reportError } from '../reportError.ts'
import { useCollectionsStore } from '../stores/collections.ts'
import { useStatsStore } from '../stores/stats.ts'

/** The collections a place belongs to, and adding it to / removing it from one. */
export function usePlaceMemberships(placeId: Ref<string>) {
	const collections = useCollectionsStore()
	const memberships = ref<Membership[]>([])

	const joined = computed(() => memberships.value.flatMap((membership) => collections.find(membership.collectionId) ?? []))
	const joinable = computed(() => collections.sorted.filter((collection) => !joined.value.includes(collection)))

	watch(placeId, async (id) => {
		memberships.value = []
		try {
			const loaded = await listMemberships({ placeId: id })
			// The sidebar may have moved on to another place meanwhile.
			if (id === placeId.value) {
				memberships.value = loaded
			}
		} catch (error) {
			reportError(t('tripbook', 'Could not load the collections of the place'), error)
		}
	}, { immediate: true })

	async function join(collectionId: string): Promise<void> {
		try {
			const created = await createMembership(placeId.value, collectionId)
			memberships.value = [...memberships.value, created]
			void useStatsStore().reload()
		} catch (error) {
			reportError(t('tripbook', 'Could not add the place to the collection'), error)
		}
	}

	async function leave(collectionId: string): Promise<void> {
		const membership = memberships.value.find((candidate) => candidate.collectionId === collectionId)
		if (membership === undefined) {
			return
		}
		try {
			await deleteMembership(membership.id)
			memberships.value = memberships.value.filter((candidate) => candidate !== membership)
			void useStatsStore().reload()
		} catch (error) {
			reportError(t('tripbook', 'Could not remove the place from the collection'), error)
		}
	}

	return { joined, joinable, join, leave }
}
