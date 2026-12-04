/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { PlaceListScope } from '../../../src/composables/useRoutePlaceQuery.ts'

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

type ListedPage = Awaited<ReturnType<typeof listPlaces>>

function hostFor(scope: PlaceListScope) {
	return defineComponent({
		setup() {
			useRoutePlaceQuery(scope)
			return () => null
		},
	})
}

async function mountAt(path: string, scope: PlaceListScope = 'grid') {
	const router = createRouter({ history: createMemoryHistory(), routes })
	await router.push(path)
	mount(hostFor(scope), { global: { plugins: [router] } })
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

	it('keeps the listed places when the filter returns to them before another one arrives', async () => {
		const router = await mountAt('/')
		let arrive: (page: ListedPage) => void = () => {}
		vi.mocked(listPlaces).mockReturnValueOnce(new Promise((resolve) => {
			arrive = resolve
		}))

		await router.push('/?category=hotel')
		await router.push('/')
		arrive({ items: summaries(5), hiddenNoTravel: 0 })
		await flushPromises()

		const places = usePlacesStore()
		expect(places.items).toHaveLength(2)
		expect(places.query).toEqual({})
		expect(places.loading).toBe(false)
	})

	it('keeps a reload of the listed filter on its way when only the opened place changes', async () => {
		const router = await mountAt('/')
		let arrive: (page: ListedPage) => void = () => {}
		vi.mocked(listPlaces).mockReturnValueOnce(new Promise((resolve) => {
			arrive = resolve
		}))
		const places = usePlacesStore()

		const reload = places.relist()
		await router.push('/place/p1')
		arrive({ items: summaries(5), hiddenNoTravel: 0 })
		await reload

		expect(places.items).toHaveLength(5)
	})

	it('filters by the collection of a collection path', async () => {
		await mountAt('/collection/c1?status=planned')

		expect(usePlacesStore().query).toEqual({ status: 'planned', collection: 'c1' })
	})

	it('keeps the collection while one of its places is open', async () => {
		const router = await mountAt('/collection/c1?status=planned')

		await router.push('/collection/c1/place/p1?status=planned')
		await flushPromises()

		expect(listPlaces).toHaveBeenCalledOnce()
		expect(usePlacesStore().query).toEqual({ status: 'planned', collection: 'c1' })
	})

	describe('for the map', () => {
		it('loads every place of the filter into the map list', async () => {
			await mountAt('/map?status=visited', 'map')

			expect(listPlaces).toHaveBeenCalledWith({ status: 'visited' }, expect.any(Number), 0)
			expect(usePlacesStore().mapItems).toHaveLength(2)
		})

		it('does not reload when only the position changes', async () => {
			const router = await mountAt('/map?status=visited', 'map')

			await router.replace({ query: { status: 'visited', lat: '40', lon: '-3', z: '5' } })
			await flushPromises()

			expect(listPlaces).toHaveBeenCalledOnce()
		})

		it('reloads when the filter changes', async () => {
			const router = await mountAt('/map', 'map')

			await router.push('/map?category=hotel')
			await flushPromises()

			expect(listPlaces).toHaveBeenCalledTimes(2)
		})

		it('keeps the listed places when the filter returns to them before another one arrives', async () => {
			const router = await mountAt('/map', 'map')
			let arrive: (page: ListedPage) => void = () => {}
			vi.mocked(listPlaces).mockReturnValueOnce(new Promise((resolve) => {
				arrive = resolve
			}))

			await router.push('/map?category=hotel')
			await router.push('/map')
			arrive({ items: summaries(5), hiddenNoTravel: 0 })
			await flushPromises()

			const places = usePlacesStore()
			expect(places.mapItems).toHaveLength(2)
			expect(places.isMapLoadedFor({})).toBe(true)
		})

		it('loads again after the grid loaded the same filter', async () => {
			const router = await mountAt('/')
			await router.push('/map')
			mount(hostFor('map'), { global: { plugins: [router] } })
			await flushPromises()

			expect(usePlacesStore().mapItems).toHaveLength(2)
		})
	})
})
