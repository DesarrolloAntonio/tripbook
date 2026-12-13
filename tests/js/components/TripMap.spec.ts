/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import TripMap from '../../../src/components/TripMap.vue'
import { stopsOf } from '../../../src/models/tripStops.ts'
import { PHOTO_CLUSTER_MAX_ZOOM, PHOTO_POINT_LAYER, PHOTOS_SOURCE } from '../../../src/utils/tripMapData.ts'
import { ROUTE_SOURCE } from '../../../src/utils/tripRouteLayers.ts'
import { aStop, aTripPhoto } from '../fixtures.ts'

type Handler = (event: unknown) => void

interface FakeFeature {
	geometry: { type: 'Point', coordinates: [number, number] }
	properties: Record<string, unknown>
}

/** Records what TripMap asks of MapLibre; `handlers` plays the events MapLibre would send. */
const fake = vi.hoisted(() => ({
	maps: [] as Array<{
		options: Record<string, unknown>
		handlers: Map<string, Handler>
		sources: Map<string, unknown>
		/** What the map shows of the photos source: single photos and clusters. */
		shown: FakeFeature[]
		markers: HTMLElement[]
		fitBounds: (bounds: unknown, options: unknown) => void
		resize: () => void
		easeTo: (options: unknown) => void
	}>,
	/** By cluster id: the zoom that splits the cluster and the photo ids in it. */
	clusters: new Map<number, { expansionZoom: number, photoIds: string[] }>(),
}))

vi.mock('maplibre-gl/dist/maplibre-gl-worker.mjs?url', () => ({ default: '/worker.mjs' }))
vi.mock('maplibre-gl/dist/maplibre-gl.css', () => ({}))
vi.mock('maplibre-gl', () => {
	class FakeMap {
		options: Record<string, unknown>
		handlers = new Map<string, Handler>()
		sources = new Map<string, unknown>()
		shown: FakeFeature[] = []
		markers: HTMLElement[] = []
		fitBounds = vi.fn()
		resize = vi.fn()
		easeTo = vi.fn()
		constructor(options: Record<string, unknown> = {}) {
			this.options = options
			fake.maps.push(this)
		}

		on(event: string, layerOrHandler: string | Handler, handler?: Handler) {
			this.handlers.set(handler === undefined ? event : `${event}:${layerOrHandler as string}`, handler ?? layerOrHandler as Handler)
		}

		addSource(id: string, source: { data: unknown }) {
			this.sources.set(id, source.data)
		}

		getSource(id: string) {
			return {
				setData: (data: unknown) => this.sources.set(id, data),
				getClusterExpansionZoom: async (clusterId: number) => fake.clusters.get(clusterId)?.expansionZoom,
				getClusterLeaves: async (clusterId: number, limit: number) => (fake.clusters.get(clusterId)?.photoIds ?? [])
					.slice(0, limit).map((id) => ({ properties: { id } })),
			}
		}

		queryRenderedFeatures() {
			return this.shown
		}

		hasImage() {
			return false
		}

		addImage() {}

		addLayer() {}
		addControl() {}
		remove() {}
		getCanvas() {
			return { style: {} }
		}
	}
	class FakeMarker {
		element: HTMLElement
		map: FakeMap | undefined
		lngLat: [number, number] | undefined
		constructor(options: { element: HTMLElement }) {
			this.element = options.element
		}

		setLngLat(coords: [number, number]) {
			this.lngLat = coords
			this.element.dataset.lngLat = coords.join(',')
			return this
		}

		addTo(map: FakeMap) {
			this.map = map
			map.markers.push(this.element)
			return this
		}

		remove() {
			this.map?.markers.splice(this.map.markers.indexOf(this.element), 1)
		}
	}
	return { Map: FakeMap, Marker: FakeMarker, NavigationControl: class {}, setWorkerUrl: vi.fn() }
})

const located = aTripPhoto({ id: 'a', latitude: 64.1355, longitude: -21.8954 })
const unlocated = aTripPhoto({ id: 'b' })
const NO_ROUTE = { distanceM: 0, segments: [], legs: [] }

function mountMap(photos = [located], stops: Parameters<typeof stopsOf>[0] = [], route = NO_ROUTE) {
	return mount(TripMap, { props: { photos, stops: stopsOf(stops, photos), route, styleUrl: '/style.json' } })
}

function photoFeature(id: string): FakeFeature {
	return { geometry: { type: 'Point', coordinates: [-21.8954, 64.1355] }, properties: { id } }
}

function clusterFeature(clusterId: number, count: number): FakeFeature {
	return { geometry: { type: 'Point', coordinates: [-21.8954, 64.1355] }, properties: { cluster: true, cluster_id: clusterId, point_count: count, point_count_abbreviated: String(count) } }
}

/** A loaded map that shows `features` of the photos source. */
async function mapShowing(features: FakeFeature[]) {
	const wrapper = mountMap()
	await vi.waitFor(() => expect(fake.maps).toHaveLength(1))
	const map = fake.maps[0]!
	map.handlers.get('load')?.({})
	map.shown = features
	map.handlers.get('moveend')?.({})
	await flushPromises()
	return { wrapper, map }
}

describe('TripMap', () => {
	beforeEach(() => {
		fake.maps.length = 0
		fake.clusters.clear()
	})

	describe('thumbnails', () => {
		it('puts the preview of each photo on the map and opens the one clicked', async () => {
			const { wrapper, map } = await mapShowing([photoFeature('a')])

			expect(map.markers).toHaveLength(1)
			expect(map.markers[0]!.querySelector('img')?.src).toContain('/trip-photos/a/preview')
			map.markers[0]!.click()

			expect(wrapper.emitted('open')).toEqual([['a']])
		})

		it('shows a cluster as one of its photos with a camera icon badge, and zooms into it when clicked', async () => {
			fake.clusters.set(7, { expansionZoom: 9, photoIds: ['c', 'd'] })
			const { wrapper, map } = await mapShowing([clusterFeature(7, 12)])

			expect(map.markers[0]!.querySelector('img')?.src).toContain('/trip-photos/c/preview')
			const badge = map.markers[0]!.querySelector('.trip-map-thumbnail__count')
			expect(badge?.textContent).toBe('12')
			expect(badge?.querySelector('svg.trip-map-thumbnail__count-icon')).not.toBeNull()
			map.markers[0]!.click()
			await flushPromises()

			expect(map.easeTo).toHaveBeenCalledWith({ center: [-21.8954, 64.1355], zoom: 9 })
			expect(wrapper.emitted('open')).toBeUndefined()
			expect(wrapper.emitted('openCluster')).toBeUndefined()
		})

		it('opens all photos of a cluster that no zoom splits', async () => {
			fake.clusters.set(7, { expansionZoom: PHOTO_CLUSTER_MAX_ZOOM + 1, photoIds: ['c', 'd', 'e'] })
			const { wrapper, map } = await mapShowing([clusterFeature(7, 3)])

			map.markers[0]!.click()
			await flushPromises()

			expect(wrapper.emitted('openCluster')).toEqual([[['c', 'd', 'e']]])
			expect(wrapper.emitted('open')).toBeUndefined()
			expect(map.easeTo).not.toHaveBeenCalled()
		})

		it('keeps one thumbnail per photo while the map moves and drops those that left it', async () => {
			const { map } = await mapShowing([photoFeature('a'), photoFeature('a'), photoFeature('b')])
			expect(map.markers).toHaveLength(2)

			map.shown = [photoFeature('b')]
			map.handlers.get('moveend')?.({})

			expect(map.markers.map((marker) => marker.querySelector('img')?.src)).toEqual([expect.stringContaining('/trip-photos/b/preview')])
		})

		it('repositions an existing cluster thumbnail when its rendered coordinates move', async () => {
			fake.clusters.set(7, { expansionZoom: 9, photoIds: ['c', 'd'] })
			const { map } = await mapShowing([clusterFeature(7, 12)])
			expect(map.markers[0]!.dataset.lngLat).toBe('-21.8954,64.1355')

			map.shown = [{
				geometry: { type: 'Point', coordinates: [-21.5, 64.2] },
				properties: { cluster: true, cluster_id: 7, point_count: 12, point_count_abbreviated: '12' },
			}]
			map.handlers.get('moveend')?.({})

			expect(map.markers).toHaveLength(1)
			expect(map.markers[0]!.dataset.lngLat).toBe('-21.5,64.2')
		})

		it('leaves the dot of the map in sight when a photo has no preview', async () => {
			const { map } = await mapShowing([photoFeature('a')])

			map.markers[0]!.querySelector('img')?.dispatchEvent(new Event('error'))

			expect(map.markers[0]!.hidden).toBe(true)
		})

		it('syncs thumbnails on map idle so clusters rendered after fitBounds never stay without a thumbnail', async () => {
			fake.clusters.set(9, { expansionZoom: 12, photoIds: ['c', 'd'] })
			const wrapper = mountMap()
			await vi.waitFor(() => expect(fake.maps).toHaveLength(1))
			const map = fake.maps[0]!
			map.handlers.get('load')?.({})
			// Tiles were not ready during moveend right after fitBounds.
			map.shown = []
			map.handlers.get('moveend')?.({})
			expect(map.markers).toHaveLength(0)

			// Once tiles finish loading and MapLibre fires idle, the cluster thumbnail appears.
			map.shown = [clusterFeature(9, 2)]
			map.handlers.get('idle')?.({})
			await flushPromises()

			expect(map.markers).toHaveLength(1)
			expect(map.markers[0]!.querySelector('.trip-map-thumbnail__count')?.textContent).toBe('2')
			expect(map.markers[0]!.querySelector('img')?.src).toContain('/trip-photos/c/preview')
			wrapper.unmount()
		})
	})

	it('is left out when no photo has a position, saying how many lack one', async () => {
		const wrapper = mountMap([unlocated])
		await flushPromises()

		expect(wrapper.find('.trip-map__canvas').exists()).toBe(false)
		expect(fake.maps).toHaveLength(0)
		expect(wrapper.text()).toContain('None of the photos says where it was taken, so there is no map.')
	})

	it('shows the located photos, fits them and opens the one clicked', async () => {
		const wrapper = mountMap([located, unlocated])
		await vi.waitFor(() => expect(fake.maps).toHaveLength(1))
		const map = fake.maps[0]!

		map.handlers.get('load')?.({})
		map.handlers.get(`click:${PHOTO_POINT_LAYER}`)?.({ features: [{ properties: { id: 'a' } }] })

		expect(map.sources.get(PHOTOS_SOURCE)).toMatchObject({ features: [{ properties: { id: 'a' } }] })
		expect(map.fitBounds).toHaveBeenCalled()
		expect(wrapper.emitted('open')).toEqual([['a']])
		expect(wrapper.text()).toContain('1 photo without location')
	})

	describe('stops and route', () => {
		const photos = [
			aTripPhoto({ id: 'a', stopId: 's1', takenAt: '2026-08-12T10:00:00', latitude: 64.3, longitude: -20.3 }),
			aTripPhoto({ id: 'b', stopId: 's2', takenAt: '2026-08-12T12:00:00', latitude: 64.4, longitude: -20.1 }),
			aTripPhoto({ id: 'c', stopId: 's3', takenAt: '2026-08-12T14:00:00' }),
		]
		const stops = [aStop({ id: 's1', name: 'Geysir' }), aStop({ id: 's2' }), aStop({ id: 's3' })]
		const road = { distanceM: 9000, segments: [{ kind: 'road' as const, coordinates: [[-20.3, 64.3], [-20.2, 64.35], [-20.1, 64.4]] as [number, number][] }], legs: [] }

		async function loadedMap(route = NO_ROUTE) {
			const wrapper = mountMap(photos, stops, route)
			await vi.waitFor(() => expect(fake.maps).toHaveLength(1))
			const map = fake.maps[0]!
			map.handlers.get('load')?.({})
			return { wrapper, map }
		}

		function stopNumbers(map: { markers: HTMLElement[] }): HTMLElement[] {
			return map.markers.filter((marker) => marker.classList.contains('trip-map-stop'))
		}

		it('numbers the stops that have a position, centers on click, and offers jumping to the stop', async () => {
			const { wrapper, map } = await loadedMap()

			expect(stopNumbers(map).map((marker) => [marker.textContent, marker.title])).toEqual([['1', 'Geysir'], ['2', 'Stop 2']])
			stopNumbers(map)[1]!.click()
			await flushPromises()

			expect(map.easeTo).toHaveBeenCalledWith({ center: [-20.1, 64.4], zoom: 15 })
			expect(wrapper.emitted('openStop')).toBeUndefined()
			expect(wrapper.find('.trip-map__focus-bar').text()).toContain('Stop 2')

			await wrapper.get('.trip-map__focus-go').trigger('click')
			expect(wrapper.emitted('openStop')).toEqual([['s2']])
		})

		it('exposes focusStop and focusPoint to center the map from the timeline or lightbox', async () => {
			const { wrapper, map } = await loadedMap()

			wrapper.vm.focusStop('s1')
			await flushPromises()
			expect(map.easeTo).toHaveBeenCalledWith({ center: [-20.3, 64.3], zoom: 15 })
			expect(wrapper.find('.trip-map__focus-bar').text()).toContain('Geysir')

			wrapper.vm.focusPoint(37.3861, -5.9931)
			await flushPromises()
			expect(map.easeTo).toHaveBeenLastCalledWith({ center: [-5.9931, 37.3861], zoom: 16 })
			expect(wrapper.find('.trip-map__focus-bar').exists()).toBe(false)
		})

		it('shows the stops anew when they change', async () => {
			const { wrapper, map } = await loadedMap()

			await wrapper.setProps({ stops: stopsOf(stops.slice(1), photos) })

			expect(stopNumbers(map).map((marker) => marker.textContent)).toEqual(['1'])
		})

		it('draws the route, and the one that comes after it', async () => {
			const { wrapper, map } = await loadedMap()
			expect(map.sources.get(ROUTE_SOURCE)).toEqual({ type: 'FeatureCollection', features: [] })

			await wrapper.setProps({ route: road })

			expect(map.sources.get(ROUTE_SOURCE)).toMatchObject({ features: [{ geometry: { type: 'LineString', coordinates: road.segments[0]!.coordinates }, properties: { kind: 'road' } }] })
		})

		it('refits the bounds when the focus key changes, and recreates the map after a day without locations', async () => {
			const { wrapper, map } = await loadedMap()
			expect(map.fitBounds).toHaveBeenCalledTimes(1)

			await wrapper.setProps({ photos: [photos[0]!], focusKey: '2026-08-12' })
			expect(map.fitBounds).toHaveBeenCalledTimes(2)

			await wrapper.setProps({ photos: [unlocated], stops: [], focusKey: 'undated' })
			await flushPromises()
			expect(wrapper.find('.trip-map__canvas').exists()).toBe(false)

			await wrapper.setProps({ photos: [photos[0]!], focusKey: '2026-08-12' })
			await vi.waitFor(() => expect(fake.maps).toHaveLength(2))
		})

		it('preserves MapLibre classes on the canvas element when toggling print mode', async () => {
			const { wrapper } = await loadedMap()
			const canvas = wrapper.get('.trip-map__canvas').element
			canvas.classList.add('maplibregl-map')

			await wrapper.setProps({ printing: true })
			expect(wrapper.get('.trip-map').classes()).toContain('trip-map--printing')
			expect(canvas.classList.contains('maplibregl-map')).toBe(true)

			await wrapper.setProps({ printing: false })
			expect(wrapper.get('.trip-map').classes()).not.toContain('trip-map--printing')
			expect(canvas.classList.contains('maplibregl-map')).toBe(true)
		})

		it('applies print class synchronously on beforeprint before resizing and removes it on afterprint', async () => {
			const { wrapper, map } = await loadedMap()
			const rootEl = wrapper.get('.trip-map').element
			const hadPrintingAtResize: boolean[] = []
			vi.mocked(map.resize).mockImplementation(() => {
				hadPrintingAtResize.push(rootEl.classList.contains('trip-map--printing'))
			})

			window.dispatchEvent(new Event('beforeprint'))
			expect(rootEl.classList.contains('trip-map--printing')).toBe(true)
			expect(hadPrintingAtResize).toEqual([true])
			expect(map.fitBounds).toHaveBeenCalledTimes(2)

			window.dispatchEvent(new Event('afterprint'))
			expect(rootEl.classList.contains('trip-map--printing')).toBe(false)
			expect(hadPrintingAtResize).toEqual([true, false])
			expect(map.fitBounds).toHaveBeenCalledTimes(3)
		})

		it('uses compact attribution and generous bottom padding for thumbnails on screen and in print', async () => {
			const { map } = await loadedMap()

			expect(map.options.attributionControl).toEqual({ compact: true })
			expect(map.fitBounds).toHaveBeenCalledWith(
				expect.any(Array),
				expect.objectContaining({ padding: expect.objectContaining({ top: 72, bottom: 72 }) }),
			)

			window.dispatchEvent(new Event('beforeprint'))
			expect(map.fitBounds).toHaveBeenLastCalledWith(
				expect.any(Array),
				expect.objectContaining({ padding: expect.objectContaining({ top: 72, bottom: 72 }), animate: false }),
			)
			window.dispatchEvent(new Event('afterprint'))
		})
	})
})
