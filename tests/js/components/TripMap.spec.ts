/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import TripMap from '../../../src/components/TripMap.vue'
import { PHOTO_CLUSTER_MAX_ZOOM, PHOTO_POINT_LAYER, PHOTOS_SOURCE } from '../../../src/utils/tripMapData.ts'
import { aTripPhoto } from '../fixtures.ts'

type Handler = (event: unknown) => void

interface FakeFeature {
	geometry: { type: 'Point', coordinates: [number, number] }
	properties: Record<string, unknown>
}

/** Records what TripMap asks of MapLibre; `handlers` plays the events MapLibre would send. */
const fake = vi.hoisted(() => ({
	maps: [] as Array<{
		handlers: Map<string, Handler>
		sources: Map<string, unknown>
		/** What the map shows of the photos source: single photos and clusters. */
		shown: FakeFeature[]
		markers: HTMLElement[]
		fitBounds: (bounds: unknown, options: unknown) => void
		easeTo: (options: unknown) => void
	}>,
	/** By cluster id: the zoom that splits the cluster and the photo ids in it. */
	clusters: new Map<number, { expansionZoom: number, photoIds: string[] }>(),
}))

vi.mock('maplibre-gl/dist/maplibre-gl-worker.mjs?url', () => ({ default: '/worker.mjs' }))
vi.mock('maplibre-gl/dist/maplibre-gl.css', () => ({}))
vi.mock('maplibre-gl', () => {
	class FakeMap {
		handlers = new Map<string, Handler>()
		sources = new Map<string, unknown>()
		shown: FakeFeature[] = []
		markers: HTMLElement[] = []
		fitBounds = vi.fn()
		easeTo = vi.fn()
		constructor() {
			fake.maps.push(this)
		}

		on(event: string, layerOrHandler: string | Handler, handler?: Handler) {
			this.handlers.set(handler === undefined ? event : `${event}:${layerOrHandler as string}`, handler ?? layerOrHandler as Handler)
		}

		addSource(id: string, source: { data: unknown }) {
			this.sources.set(id, source.data)
		}

		getSource() {
			return {
				setData: vi.fn(),
				getClusterExpansionZoom: async (clusterId: number) => fake.clusters.get(clusterId)?.expansionZoom,
				getClusterLeaves: async (clusterId: number, limit: number) => (fake.clusters.get(clusterId)?.photoIds ?? [])
					.slice(0, limit).map((id) => ({ properties: { id } })),
			}
		}

		querySourceFeatures() {
			return this.shown
		}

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
		constructor(options: { element: HTMLElement }) {
			this.element = options.element
		}

		setLngLat() {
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

function photoFeature(id: string): FakeFeature {
	return { geometry: { type: 'Point', coordinates: [-21.8954, 64.1355] }, properties: { id } }
}

function clusterFeature(clusterId: number, count: number): FakeFeature {
	return { geometry: { type: 'Point', coordinates: [-21.8954, 64.1355] }, properties: { cluster: true, cluster_id: clusterId, point_count: count, point_count_abbreviated: String(count) } }
}

/** A loaded map that shows `features` of the photos source. */
async function mapShowing(features: FakeFeature[]) {
	const wrapper = mount(TripMap, { props: { photos: [located], styleUrl: '/style.json' } })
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

		it('shows a cluster as one of its photos with their count, and zooms into it when clicked', async () => {
			fake.clusters.set(7, { expansionZoom: 9, photoIds: ['c', 'd'] })
			const { wrapper, map } = await mapShowing([clusterFeature(7, 12)])

			expect(map.markers[0]!.querySelector('img')?.src).toContain('/trip-photos/c/preview')
			expect(map.markers[0]!.textContent).toBe('12')
			map.markers[0]!.click()
			await flushPromises()

			expect(map.easeTo).toHaveBeenCalledWith({ center: [-21.8954, 64.1355], zoom: 9 })
			expect(wrapper.emitted('open')).toBeUndefined()
		})

		it('opens the first photo of a cluster that no zoom splits', async () => {
			fake.clusters.set(7, { expansionZoom: PHOTO_CLUSTER_MAX_ZOOM + 1, photoIds: ['c', 'd'] })
			const { wrapper, map } = await mapShowing([clusterFeature(7, 2)])

			map.markers[0]!.click()
			await flushPromises()

			expect(wrapper.emitted('open')).toEqual([['c']])
			expect(map.easeTo).not.toHaveBeenCalled()
		})

		it('keeps one thumbnail per photo while the map moves and drops those that left it', async () => {
			const { map } = await mapShowing([photoFeature('a'), photoFeature('a'), photoFeature('b')])
			expect(map.markers).toHaveLength(2)

			map.shown = [photoFeature('b')]
			map.handlers.get('moveend')?.({})

			expect(map.markers.map((marker) => marker.querySelector('img')?.src)).toEqual([expect.stringContaining('/trip-photos/b/preview')])
		})

		it('leaves the dot of the map in sight when a photo has no preview', async () => {
			const { map } = await mapShowing([photoFeature('a')])

			map.markers[0]!.querySelector('img')?.dispatchEvent(new Event('error'))

			expect(map.markers[0]!.hidden).toBe(true)
		})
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
