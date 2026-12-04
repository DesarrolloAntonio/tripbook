/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import TripMap from '../../../src/components/TripMap.vue'
import { PHOTO_POINT_LAYER, PHOTOS_SOURCE } from '../../../src/utils/tripMapData.ts'
import { aTripPhoto } from '../fixtures.ts'

type Handler = (event: unknown) => void

/** Records what TripMap asks of MapLibre; `handlers` plays the events MapLibre would send. */
const fake = vi.hoisted(() => ({
	maps: [] as Array<{
		handlers: Map<string, Handler>
		sources: Map<string, unknown>
		fitBounds: (bounds: unknown, options: unknown) => void
	}>,
}))

vi.mock('maplibre-gl/dist/maplibre-gl-worker.mjs?url', () => ({ default: '/worker.mjs' }))
vi.mock('maplibre-gl/dist/maplibre-gl.css', () => ({}))
vi.mock('maplibre-gl', () => {
	class FakeMap {
		handlers = new Map<string, Handler>()
		sources = new Map<string, unknown>()
		fitBounds = vi.fn()
		constructor() {
			fake.maps.push(this)
		}

		on(event: string, layerOrHandler: string | Handler, handler?: Handler) {
			this.handlers.set(handler === undefined ? event : `${event}:${layerOrHandler as string}`, handler ?? layerOrHandler as Handler)
		}

		addSource(id: string, source: { data: unknown }) {
			this.sources.set(id, source.data)
		}

		addLayer() {}
		addControl() {}
		remove() {}
		getCanvas() {
			return { style: {} }
		}
	}
	return { Map: FakeMap, NavigationControl: class {}, setWorkerUrl: vi.fn() }
})

const located = aTripPhoto({ id: 'a', latitude: 64.1355, longitude: -21.8954 })
const unlocated = aTripPhoto({ id: 'b' })

describe('TripMap', () => {
	beforeEach(() => {
		fake.maps.length = 0
	})

	it('is left out when no photo has a position, saying how many lack one', async () => {
		const wrapper = mount(TripMap, { props: { photos: [unlocated], styleUrl: '/style.json' } })
		await flushPromises()

		expect(wrapper.find('.trip-map__canvas').exists()).toBe(false)
		expect(fake.maps).toHaveLength(0)
		expect(wrapper.text()).toContain('None of the photos says where it was taken, so there is no map.')
	})

	it('shows the located photos, fits them and opens the one clicked', async () => {
		const wrapper = mount(TripMap, { props: { photos: [located, unlocated], styleUrl: '/style.json' } })
		await vi.waitFor(() => expect(fake.maps).toHaveLength(1))
		const map = fake.maps[0]!

		map.handlers.get('load')?.({})
		map.handlers.get(`click:${PHOTO_POINT_LAYER}`)?.({ features: [{ properties: { id: 'a' } }] })

		expect(map.sources.get(PHOTOS_SOURCE)).toMatchObject({ features: [{ properties: { id: 'a' } }] })
		expect(map.fitBounds).toHaveBeenCalled()
		expect(wrapper.emitted('open')).toEqual([['a']])
		expect(wrapper.text()).toContain('1 photo without location')
	})
})
