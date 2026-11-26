/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Mock } from 'vitest'

import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import MapCanvas from '../../../src/components/MapCanvas.vue'
import { addCategoryIcons } from '../../../src/utils/categoryIcons.ts'
import { CLUSTER_LAYER, HOME_SOURCE, PLACES_SOURCE, POINT_LAYER } from '../../../src/utils/mapLayers.ts'
import { aSummary } from '../fixtures.ts'

type Handler = (event: unknown) => void

/** Records what MapCanvas asks of MapLibre; `fire` plays the events MapLibre would send. */
const fake = vi.hoisted(() => ({
	instances: [] as Array<{
		options: Record<string, unknown>
		handlers: Map<string, Handler>
		sources: Map<string, { data: unknown, setData: (data: unknown) => void, getClusterExpansionZoom: (id: number) => Promise<number> }>
		fitBounds: (bounds: unknown, options: unknown) => void
		easeTo: (options: unknown) => void
		addControl: Mock
		remove: () => void
	}>,
}))

vi.mock('../../../src/utils/categoryIcons.ts', () => ({ addCategoryIcons: vi.fn() }))

vi.mock('maplibre-gl/dist/maplibre-gl-worker.mjs?url', () => ({ default: '/worker.mjs' }))

vi.mock('maplibre-gl', () => {
	class FakeMap {
		handlers = new Map<string, Handler>()
		sources = new Map()
		layers: string[] = []
		fitBounds = vi.fn()
		easeTo = vi.fn()
		remove = vi.fn()
		addControl = vi.fn()
		getCanvas = () => ({ style: {} })
		getCenter = () => ({ lat: 40.5, lng: -3.5 })
		getZoom = () => 6
		options: Record<string, unknown>
		constructor(options: Record<string, unknown>) {
			this.options = options
			fake.instances.push(this)
		}

		on(type: string, ...rest: Array<string | Handler>): void {
			const handler = rest.pop() as Handler
			this.handlers.set([type, ...rest].join(':'), handler)
		}

		addSource(id: string, spec: { data: unknown }): void {
			this.sources.set(id, {
				data: spec.data,
				setData(data: unknown) {
					this.data = data
				},
				getClusterExpansionZoom: async () => 9,
			})
		}

		getSource(id: string) {
			return this.sources.get(id)
		}

		addLayer(layer: { id: string }): void {
			this.layers.push(layer.id)
		}
	}
	class NavigationControl {}
	return { Map: FakeMap, NavigationControl, setWorkerUrl: vi.fn() }
})

const PLACES = [
	aSummary({ id: 'with', latitude: 40, longitude: -3 }),
	aSummary({ id: 'without', latitude: null, longitude: null }),
]

function currentMap() {
	const map = fake.instances.at(-1)
	if (map === undefined) {
		throw new Error('No map was created')
	}
	return map
}

async function mountCanvas(props: Partial<InstanceType<typeof MapCanvas>['$props']> = {}) {
	const wrapper = mount(MapCanvas, { props: { places: PLACES, styleUrl: 'https://tiles.example/style', initialPosition: null, ...props } })
	// The map is created after the dynamic import of MapLibre.
	await vi.waitFor(() => currentMap())
	currentMap().handlers.get('load')?.({})
	return wrapper
}

describe('MapCanvas', () => {
	beforeEach(() => {
		fake.instances.length = 0
	})

	it('puts only the places with coordinates on the map', async () => {
		await mountCanvas()

		const data = currentMap().sources.get(PLACES_SOURCE)?.data as { features: Array<{ properties: { id: string } }> }
		expect(data.features.map((feature) => feature.properties.id)).toEqual(['with'])
	})

	it('registers the category icons in the marker text color', async () => {
		await mountCanvas()

		expect(addCategoryIcons).toHaveBeenCalledWith(currentMap(), expect.stringMatching(/^#/))
	})

	it('is interactive with navigation controls by default', async () => {
		await mountCanvas()

		expect(currentMap().options.interactive).toBe(true)
		expect(currentMap().addControl).toHaveBeenCalledOnce()
	})

	it('shows a static picture without controls when it is a static view', async () => {
		await mountCanvas({ staticView: true })

		expect(currentMap().options.interactive).toBe(false)
		expect(currentMap().addControl).not.toHaveBeenCalled()
	})

	it('shows the home as its own source', async () => {
		await mountCanvas({ home: { lat: 41, lon: -4 } })

		const data = currentMap().sources.get(HOME_SOURCE)?.data as { features: unknown[] }
		expect(data.features).toHaveLength(1)
	})

	it('emits select with the id of the clicked place', async () => {
		const wrapper = await mountCanvas()

		currentMap().handlers.get(`click:${POINT_LAYER}`)?.({ features: [{ properties: { id: 'with' } }] })

		expect(wrapper.emitted('select')).toEqual([['with']])
	})

	it('zooms into a clicked cluster', async () => {
		await mountCanvas()

		currentMap().handlers.get(`click:${CLUSTER_LAYER}`)?.({
			features: [{ properties: { cluster_id: 7 }, geometry: { type: 'Point', coordinates: [-3, 40] } }],
		})
		await flushPromises()

		expect(currentMap().easeTo).toHaveBeenCalledWith({ center: [-3, 40], zoom: 9 })
	})

	it('starts at the given position and does not fit the places', async () => {
		await mountCanvas({ initialPosition: { lat: 41, lon: -4, zoom: 7 } })

		expect(currentMap().options).toMatchObject({ center: [-4, 41], zoom: 7 })
		expect(currentMap().fitBounds).not.toHaveBeenCalled()
	})

	it('fits the places with padding when there is no position', async () => {
		await mountCanvas()

		expect(currentMap().fitBounds).toHaveBeenCalledWith([-3, 40, -3, 40], expect.objectContaining({ padding: 40 }))
	})

	it('fits the places that arrive after the style loaded, once', async () => {
		const wrapper = await mountCanvas({ places: [] })
		expect(currentMap().fitBounds).not.toHaveBeenCalled()

		await wrapper.setProps({ places: PLACES })
		await wrapper.setProps({ places: [...PLACES, aSummary({ id: 'more', latitude: 41, longitude: -2 })] })

		expect(currentMap().fitBounds).toHaveBeenCalledTimes(1)
		expect(currentMap().sources.get(PLACES_SOURCE)?.data).toMatchObject({ features: [{}, {}] })
	})

	it('emits the position when the map stops moving', async () => {
		const wrapper = await mountCanvas()

		currentMap().handlers.get('moveend')?.({})

		expect(wrapper.emitted('move')).toEqual([[{ lat: 40.5, lon: -3.5, zoom: 6 }]])
	})

	it('removes the map when unmounted', async () => {
		const wrapper = await mountCanvas()

		wrapper.unmount()

		expect(currentMap().remove).toHaveBeenCalled()
	})
})
