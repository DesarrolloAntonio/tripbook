/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Mock } from 'vitest'

import { showError } from '@nextcloud/dialogs'
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import MapCanvas from '../../../src/components/MapCanvas.vue'
import { useCategoriesStore } from '../../../src/stores/categories.ts'
import { addCategoryIcons } from '../../../src/utils/categoryIcons.ts'
import { CLUSTER_LAYER, HOME_SOURCE, PLACES_SOURCE, POINT_LAYER } from '../../../src/utils/mapLayers.ts'
import { aCategory, aSummary } from '../fixtures.ts'

type Handler = (event: unknown) => void

/** Records what MapCanvas asks of MapLibre; `fire` plays the events MapLibre would send. */
const fake = vi.hoisted(() => ({
	/** Makes the next map fail to start, as without WebGL. */
	failNext: false,
	instances: [] as Array<{
		options: Record<string, unknown>
		handlers: Map<string, Handler>
		sources: Map<string, { data: unknown, setData: (data: unknown) => void, getClusterExpansionZoom: (id: number) => Promise<number> }>
		fitBounds: (bounds: unknown, options: unknown) => void
		easeTo: (options: unknown) => void
		jumpTo: (options: unknown) => void
		addControl: Mock
		remove: () => void
	}>,
	popups: [] as Array<{
		options: Record<string, unknown>
		lngLat: [number, number] | null
		content: HTMLElement | null
		remove: Mock
	}>,
	markers: [] as Array<{
		options: Record<string, unknown>
		lngLat: [number, number]
		handlers: Map<string, Handler>
		remove: Mock
	}>,
}))

vi.mock('@nextcloud/dialogs')
vi.mock('../../../src/utils/categoryIcons.ts', async (importOriginal) => ({ ...await importOriginal<object>(), addCategoryIcons: vi.fn() }))

vi.mock('maplibre-gl/dist/maplibre-gl-worker.mjs?url', () => ({ default: '/worker.mjs' }))

vi.mock('maplibre-gl', () => {
	class FakeMap {
		handlers = new Map<string, Handler>()
		sources = new Map()
		layers: string[] = []
		fitBounds = vi.fn()
		easeTo = vi.fn()
		jumpTo = vi.fn()
		remove = vi.fn()
		addControl = vi.fn()
		getCanvas = () => ({ style: {} })
		getCenter = () => ({ lat: 40.5, lng: -3.5 })
		getZoom = () => 6
		// Only Spain is in view.
		getBounds = () => ({ contains: ([lon, lat]: [number, number]) => lon > -10 && lon < 4 && lat > 36 && lat < 44 })
		options: Record<string, unknown>
		constructor(options: Record<string, unknown>) {
			if (fake.failNext) {
				fake.failNext = false
				throw new Error('WebGL is not supported')
			}
			this.options = options
			fake.instances.push(this)
		}

		on(type: string, ...rest: Array<string | Handler>): void {
			const handler = rest.pop() as Handler
			// Several parts of the component listen to the same event: all of them hear it.
			const key = [type, ...rest].join(':')
			const earlier = this.handlers.get(key)
			this.handlers.set(key, (event) => {
				earlier?.(event)
				handler(event)
			})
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
	class FakePopup {
		lngLat: [number, number] | null = null
		content: HTMLElement | null = null
		remove = vi.fn()
		options: Record<string, unknown>
		constructor(options: Record<string, unknown>) {
			this.options = options
			fake.popups.push(this)
		}

		setLngLat(lngLat: [number, number]): this {
			this.lngLat = lngLat
			return this
		}

		setDOMContent(content: HTMLElement): this {
			this.content = content
			return this
		}

		addTo(): this {
			return this
		}
	}
	class FakeMarker {
		handlers = new Map<string, Handler>()
		lngLat: [number, number] = [0, 0]
		remove = vi.fn()
		options: Record<string, unknown>
		constructor(options: Record<string, unknown>) {
			this.options = options
			fake.markers.push(this)
		}

		setLngLat(lngLat: [number, number]): this {
			this.lngLat = lngLat
			return this
		}

		getLngLat() {
			return { lng: this.lngLat[0], lat: this.lngLat[1] }
		}

		addTo(): this {
			return this
		}

		on(type: string, handler: Handler): this {
			this.handlers.set(type, handler)
			return this
		}
	}
	return { Map: FakeMap, Marker: FakeMarker, Popup: FakePopup, NavigationControl, setWorkerUrl: vi.fn() }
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
		setActivePinia(createPinia())
		fake.instances.length = 0
		fake.markers.length = 0
		fake.popups.length = 0
	})

	it('puts only the places with coordinates on the map', async () => {
		await mountCanvas()

		const data = currentMap().sources.get(PLACES_SOURCE)?.data as { features: Array<{ properties: { id: string } }> }
		expect(data.features.map((feature) => feature.properties.id)).toEqual(['with'])
	})

	it('draws a place of a custom category with its icon and color, and again when the category changes', async () => {
		const categories = useCategoriesStore()
		categories.items = [aCategory({ id: 'k1', icon: 'coffee', color: 'brown' })]
		const wrapper = await mountCanvas({ places: [aSummary({ id: 'mine', category: 'k1' })] })
		const properties = () => (currentMap().sources.get(PLACES_SOURCE)?.data as { features: Array<{ properties: object }> }).features[0]?.properties

		expect(properties()).toMatchObject({ image: 'custom-coffee', color: 'brown' })

		categories.items = [aCategory({ id: 'k1', icon: 'beach', color: 'teal' })]
		await flushPromises()
		expect(properties()).toMatchObject({ image: 'custom-beach', color: 'teal' })
		wrapper.unmount()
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

	describe('hover card', () => {
		const hovered = { features: [{ properties: { id: 'with' }, geometry: { type: 'Point', coordinates: [-3, 40] } }] }

		it('shows the name and the drive time of the place under the pointer, without a close button', async () => {
			const place = aSummary({ id: 'with', name: 'Eiffel Tower', latitude: 40, longitude: -3, travel: { status: 'ok', durationS: 3600, distanceM: 90_000 } })
			await mountCanvas({ places: [place], home: { lat: 41, lon: -4 } })

			currentMap().handlers.get(`mouseenter:${POINT_LAYER}`)?.(hovered)

			const popup = fake.popups[0]
			expect(popup?.options.closeButton).toBe(false)
			expect(popup?.lngLat).toEqual([-3, 40])
			expect(popup?.content?.textContent).toContain('Eiffel Tower')
			expect(popup?.content?.textContent).toContain('1 h')
		})

		it('hides when the pointer leaves the place', async () => {
			await mountCanvas()

			currentMap().handlers.get(`mouseleave:${POINT_LAYER}`)?.({})

			expect(fake.popups[0]?.remove).toHaveBeenCalled()
		})

		it('hides when the map starts to move', async () => {
			await mountCanvas()

			currentMap().handlers.get('movestart')?.({})

			expect(fake.popups[0]?.remove).toHaveBeenCalled()
		})

		it('hides when the places are replaced', async () => {
			const wrapper = await mountCanvas()

			await wrapper.setProps({ places: [] })

			expect(fake.popups[0]?.remove).toHaveBeenCalled()
		})

		it('still opens the place on click', async () => {
			const wrapper = await mountCanvas()

			currentMap().handlers.get(`mouseenter:${POINT_LAYER}`)?.(hovered)
			currentMap().handlers.get(`click:${POINT_LAYER}`)?.({ features: hovered.features })

			expect(wrapper.emitted('select')).toEqual([['with']])
		})

		it('has no card on a static picture', async () => {
			await mountCanvas({ staticView: true })

			expect(fake.popups).toHaveLength(0)
		})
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

	it('goes where it is told to look afterwards, e.g. to a place shown on the map', async () => {
		const wrapper = await mountCanvas({ initialPosition: { lat: 41, lon: -4, zoom: 7 }, lookAt: { lat: 41, lon: -4, zoom: 7 } })

		await wrapper.setProps({ lookAt: { lat: 43.3, lon: -8.4, zoom: 12 } })

		expect(currentMap().jumpTo).toHaveBeenCalledWith({ center: [-8.4, 43.3], zoom: 12 })
	})

	it('stays put when told to look where it already looks: its own position coming back', async () => {
		const wrapper = await mountCanvas({ initialPosition: { lat: 41, lon: -4, zoom: 7 }, lookAt: null })

		await wrapper.setProps({ lookAt: { lat: 40.500001, lon: -3.5, zoom: 6 } })

		expect(currentMap().jumpTo).not.toHaveBeenCalled()
	})

	it('fits the places with padding when there is no position', async () => {
		await mountCanvas()

		expect(currentMap().fitBounds).toHaveBeenCalledWith([-3, 40, -3, 40], expect.objectContaining({ padding: 64 }))
	})

	it('re-fits all places on demand when clicking the Show all button', async () => {
		const wrapper = await mountCanvas({ initialPosition: { lat: 41, lon: -4, zoom: 7 } })
		expect(currentMap().fitBounds).not.toHaveBeenCalled()

		await wrapper.get('.map-canvas__fit').trigger('click')

		expect(currentMap().fitBounds).toHaveBeenCalledWith([-3, 40, -3, 40], expect.objectContaining({ padding: 64 }))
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

	it('reports a map that cannot start and says that it is not available', async () => {
		fake.failNext = true

		const wrapper = mount(MapCanvas, { props: { places: PLACES, styleUrl: 'https://tiles.example/style', initialPosition: null } })
		await vi.waitFor(() => expect(wrapper.text()).toContain('The map is not available'))

		expect(showError).toHaveBeenCalledWith('Could not load the map')
		expect(fake.instances).toHaveLength(0)
	})

	it('removes the map when unmounted', async () => {
		const wrapper = await mountCanvas()

		wrapper.unmount()

		expect(currentMap().remove).toHaveBeenCalled()
	})

	describe('when pickable', () => {
		it('emits the clicked point', async () => {
			const wrapper = await mountCanvas({ places: [], pickable: true })

			currentMap().handlers.get('click')?.({ lngLat: { lat: 41.5, lng: -2.5 } })

			expect(wrapper.emitted('pick')).toEqual([[{ lat: 41.5, lon: -2.5 }]])
		})

		it('does not pick by default', async () => {
			await mountCanvas()

			expect(currentMap().handlers.has('click')).toBe(false)
		})

		it('shows the pin as one draggable marker that emits where it was dropped', async () => {
			const wrapper = await mountCanvas({ places: [], pickable: true, pin: { lat: 40, lon: -3 } })

			const marker = fake.markers[0]
			expect(fake.markers).toHaveLength(1)
			expect(marker?.options.draggable).toBe(true)
			expect(marker?.lngLat).toEqual([-3, 40])
			// The user drags it.
			marker!.lngLat = [-3.1, 40.2]
			marker?.handlers.get('dragend')?.({})

			expect(wrapper.emitted('pick')).toEqual([[{ lat: 40.2, lon: -3.1 }]])
		})

		it('moves the marker to a new pin and brings a pin out of view into view', async () => {
			const wrapper = await mountCanvas({ places: [], pickable: true, pin: { lat: 40, lon: -3 } })

			await wrapper.setProps({ pin: { lat: 40.1, lon: -3.2 } })
			expect(fake.markers).toHaveLength(1)
			expect(fake.markers[0]?.lngLat).toEqual([-3.2, 40.1])
			expect(currentMap().easeTo).not.toHaveBeenCalled()

			await wrapper.setProps({ pin: { lat: 48.85, lon: 2.29 } })
			expect(currentMap().easeTo).toHaveBeenCalledWith(expect.objectContaining({ center: [2.29, 48.85] }))
		})

		it('removes the marker when the pin is cleared', async () => {
			const wrapper = await mountCanvas({ places: [], pickable: true, pin: { lat: 40, lon: -3 } })

			await wrapper.setProps({ pin: null })

			expect(fake.markers[0]?.remove).toHaveBeenCalled()
		})
	})
})
