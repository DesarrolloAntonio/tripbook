/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createMembership, deleteMembership } from '../../../src/api/memberships.ts'
import { listPlaces } from '../../../src/api/places.ts'
import { useMembershipsStore } from '../../../src/stores/memberships.ts'
import { usePlacesStore } from '../../../src/stores/places.ts'
import { aMembership, summaries } from '../fixtures.ts'

vi.mock('../../../src/api/memberships.ts')
vi.mock('../../../src/api/places.ts')
const reloadStats = vi.hoisted(() => vi.fn())
vi.mock('../../../src/stores/stats.ts', () => ({ useStatsStore: () => ({ reload: reloadStats }) }))

/** The grid showing collection `c1` with place-1 and place-2. */
async function viewingCollection() {
	vi.mocked(listPlaces).mockResolvedValue({ items: summaries(2), hiddenNoTravel: 0 })
	const places = usePlacesStore()
	places.setQuery({ collection: 'c1' })
	await places.loadPage(true)
	return places
}

describe('memberships store', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		vi.resetAllMocks()
	})

	it('refreshes the counters after joining', async () => {
		vi.mocked(createMembership).mockResolvedValue(aMembership({ collectionId: 'c1' }))

		await useMembershipsStore().join('place-1', 'c1')

		expect(reloadStats).toHaveBeenCalledOnce()
	})

	it('takes a place out of the collection being viewed', async () => {
		const places = await viewingCollection()
		vi.mocked(deleteMembership).mockResolvedValue({ id: 'membership-1', version: 2 })

		await useMembershipsStore().leave(aMembership({ collectionId: 'c1' }))

		expect(places.items.map((place) => place.id)).toEqual(['place-2'])
		expect(reloadStats).toHaveBeenCalledOnce()
	})

	it('applies several changes and returns only the failures', async () => {
		const places = await viewingCollection()
		const offline = new Error('offline')
		vi.mocked(createMembership).mockRejectedValue(offline)
		vi.mocked(deleteMembership).mockResolvedValue({ id: 'membership-1', version: 2 })

		const failures = await useMembershipsStore().change('place-2', ['c2'], [aMembership({ placeId: 'place-2', collectionId: 'c1' })])

		expect(failures).toEqual([offline])
		expect(places.items.map((place) => place.id)).toEqual(['place-1'])
		expect(reloadStats).toHaveBeenCalledOnce()
	})

	it('changes nothing when every change failed', async () => {
		vi.mocked(createMembership).mockRejectedValue(new Error('offline'))

		await useMembershipsStore().change('place-1', ['c2'], [])

		expect(reloadStats).not.toHaveBeenCalled()
	})
})
