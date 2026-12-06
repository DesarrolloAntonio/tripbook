/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Router } from 'vue-router'

import { mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent } from 'vue'
import { createMemoryHistory, createRouter } from 'vue-router'
import { useMapPosition } from '../../../src/composables/useMapPosition.ts'
import { MAP_POSITION_STORAGE_KEY } from '../../../src/models/mapPosition.ts'
import { routes } from '../../../src/router.ts'

const POSITION = { lat: 40.5, lon: -3.5, zoom: 6 }

async function setup(path: string) {
	const router: Router = createRouter({ history: createMemoryHistory(), routes })
	await router.push(path)
	let position!: ReturnType<typeof useMapPosition>
	const Host = defineComponent({
		setup() {
			position = useMapPosition()
			return () => null
		},
	})
	mount(Host, { global: { plugins: [router] } })
	return { router, position }
}

describe('useMapPosition', () => {
	beforeEach(() => {
		localStorage.clear()
	})

	afterEach(() => {
		vi.restoreAllMocks()
	})

	it('starts at the saved position when the URL has none', async () => {
		localStorage.setItem(MAP_POSITION_STORAGE_KEY, JSON.stringify(POSITION))

		const { position } = await setup('/map')

		expect(position.initial).toEqual(POSITION)
	})

	it('remembers a position in the URL next to the filters, and in the storage', async () => {
		const { router, position } = await setup('/map?status=visited')

		await position.remember(POSITION)

		expect(router.currentRoute.value.query).toEqual({ status: 'visited', lat: '40.50000', lon: '-3.50000', z: '6.00' })
		expect(JSON.parse(localStorage.getItem(MAP_POSITION_STORAGE_KEY) ?? '')).toEqual(POSITION)
	})

	it('still updates the URL when the storage refuses to save', async () => {
		vi.spyOn(Storage.prototype, 'setItem').mockImplementation(() => {
			throw new DOMException('full', 'QuotaExceededError')
		})
		const { router, position } = await setup('/map')

		await position.remember(POSITION)

		expect(router.currentRoute.value.query.lat).toBe('40.50000')
	})

	it('starts without a position when the storage cannot be read', async () => {
		vi.spyOn(Storage.prototype, 'getItem').mockImplementation(() => {
			throw new DOMException('blocked', 'SecurityError')
		})

		const { position } = await setup('/map')

		expect(position.initial).toBeNull()
	})

	it('keeps the position of the URL when the filter changes', async () => {
		const { position } = await setup('/map?lat=41&lon=-4&z=7')

		expect(position.withPosition({ category: 'hotel' })).toEqual({ category: 'hotel', lat: '41.00000', lon: '-4.00000', z: '7.00' })
	})

	it('follows the position of the URL, which Back, Forward and "Show on map" change', async () => {
		const { router, position } = await setup('/map')
		expect(position.requested.value).toBeNull()

		await router.push('/map/place/p1?lat=43.3&lon=-8.4&z=12')

		expect(position.requested.value).toEqual({ lat: 43.3, lon: -8.4, zoom: 12 })
	})

	it('leaves the query alone when the URL has no position', async () => {
		const { position } = await setup('/map')

		expect(position.withPosition({ category: 'hotel' })).toEqual({ category: 'hotel' })
	})
})
