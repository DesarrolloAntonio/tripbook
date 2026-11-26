/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent } from 'vue'
import { createMemoryHistory, createRouter } from 'vue-router'
import { listPlaces } from '../../../src/api/places.ts'
import { useRoutePlaceQuery } from '../../../src/composables/useRoutePlaceQuery.ts'
import { routes } from '../../../src/router.ts'
import { usePlacesStore } from '../../../src/stores/places.ts'
import { summaries } from '../fixtures.ts'

vi.mock('../../../src/api/places.ts')

const Host = defineComponent({
	setup() {
		useRoutePlaceQuery()
		return () => null
	},
})

async function mountAt(path: string) {
	const router = createRouter({ history: createMemoryHistory(), routes })
	await router.push(path)
	mount(Host, { global: { plugins: [router] } })
	await flushPromises()
	return router
}

describe('useRoutePlaceQuery', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		vi.resetAllMocks()
		vi.mocked(listPlaces).mockResolvedValue({ items: summaries(2), hiddenNoTravel: 0 })
	})

	it('loads the first page with the filter of the URL', async () => {
		await mountAt('/?status=visited&maxDrive=3600')

		expect(listPlaces).toHaveBeenCalledOnce()
		expect(usePlacesStore().query).toEqual({ status: 'visited', maxDriveSeconds: 3600 })
	})

	it('reloads once when the filter changes', async () => {
		const router = await mountAt('/')

		await router.push('/?category=hotel')
		await flushPromises()

		expect(listPlaces).toHaveBeenCalledTimes(2)
		expect(listPlaces).toHaveBeenLastCalledWith({ category: 'hotel' }, expect.any(Number), 0)
	})

	it('does not reload when only the opened place changes', async () => {
		const router = await mountAt('/?tag=lake')

		await router.push('/place/p1?tag=lake')
		await router.push('/?tag=lake')
		await flushPromises()

		expect(listPlaces).toHaveBeenCalledOnce()
	})

	it('filters by the collection of a collection path', async () => {
		await mountAt('/collection/c1?status=planned')

		expect(usePlacesStore().query).toEqual({ status: 'planned', collection: 'c1' })
	})
})
