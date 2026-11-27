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

/**
 * The collections a place belongs to, and adding it to / removing it from one. They load at once
 * (and again whenever the place changes), or only on `load()` when `lazy`: a grid of cards
 * should not ask for the collections of every place.
 */
export function usePlaceMemberships(placeId: Ref<string>, { lazy = false } = {}) {
	const collections = useCollectionsStore()
	const memberships = ref<Membership[]>([])

	const joined = computed(() => memberships.value.flatMap((membership) => collections.find(membership.collectionId) ?? []))
	const joinable = computed(() => collections.sorted.filter((collection) => !joined.value.includes(collection)))

	async function load(): Promise<void> {
		const id = placeId.value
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
	}

	watch(placeId, load, { immediate: !lazy })

	function isJoined(collectionId: string): boolean {
		return memberships.value.some((membership) => membership.collectionId === collectionId)
	}

	/** Puts the place into the collection or takes it out. */
	function setJoined(collectionId: string, joined: boolean): Promise<void> {
		return joined ? join(collectionId) : leave(collectionId)
	}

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

	return { joined, joinable, load, isJoined, setJoined, join, leave }
}
