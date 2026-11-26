/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Membership } from '../../../src/api/types.ts'

import { flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { ref } from 'vue'
import { createMembership, listMemberships } from '../../../src/api/memberships.ts'
import { usePlaceMemberships } from '../../../src/composables/usePlaceMemberships.ts'
import { useCollectionsStore } from '../../../src/stores/collections.ts'
import { aCollection } from '../fixtures.ts'

vi.mock('../../../src/api/memberships.ts')
vi.mock('../../../src/stores/stats.ts', () => ({ useStatsStore: () => ({ reload: vi.fn() }) }))

function aMembership(collectionId: string): Membership {
	return { id: `m-${collectionId}`, version: 1, deleted: false, createdAt: '', updatedAt: '', placeId: 'p1', collectionId }
}

describe('usePlaceMemberships', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		vi.resetAllMocks()
		useCollectionsStore().items = [aCollection({ id: 'c1', name: 'Capitals' }), aCollection({ id: 'c2', name: 'Beaches' })]
	})

	it('offers only the collections the place is not in', async () => {
		vi.mocked(listMemberships).mockResolvedValue([aMembership('c1')])

		const { joined, joinable } = usePlaceMemberships(ref('p1'))
		await flushPromises()

		expect(joined.value.map((collection) => collection.name)).toEqual(['Capitals'])
		expect(joinable.value.map((collection) => collection.name)).toEqual(['Beaches'])
	})

	it('adds the place to a collection', async () => {
		vi.mocked(listMemberships).mockResolvedValue([])
		vi.mocked(createMembership).mockResolvedValue(aMembership('c2'))
		const { joined, join } = usePlaceMemberships(ref('p1'))
		await flushPromises()

		await join('c2')

		expect(createMembership).toHaveBeenCalledWith('p1', 'c2')
		expect(joined.value.map((collection) => collection.name)).toEqual(['Beaches'])
	})
})
