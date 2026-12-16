/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import TripsOverviewMap from '../../../src/components/TripsOverviewMap.vue'
import { aTripSummary } from '../fixtures.ts'

type Handler = (event?: unknown) => void

const fake = vi.hoisted(() => ({
	maps: [] as Array<{
		handlers: Map<string, Handler>
		sources: Map<string, unknown>
		layers: Array<Record<string, unknown>>
		fitBounds: ReturnType<typeof vi.fn>
	}>,
	popups: [] as Array<{
		setLngLat: ReturnType<typeof vi.fn>
		setDOMContent: ReturnType<typeof vi.fn>
		addTo: ReturnType<typeof vi.fn>
		remove: ReturnType<typeof vi.fn>
	}>,
}))

vi.mock('maplibre-gl/dist/maplibre-gl-worker.mjs?url', () => ({ default: '/worker.mjs' }))
vi.mock('maplibre-gl/dist/maplibre-gl.css', () => ({}))
vi.mock('maplibre-gl', () => {
	class FakeMap {
		handlers = new Map<string, Handler>()
		sources = new Map<string, unknown>()
		layers: Array<Record<string, unknown>> = []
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

		getSource(id: string) {
			if (!this.sources.has(id)) {
				return undefined
			}
			return {
				setData: (data: unknown) => this.sources.set(id, data),
			}
		}

		addLayer(layer: Record<string, unknown>) {
			this.layers.push(layer)
		}

		addControl() {}
		remove() {}
		getCanvas() {
			return { style: {} }
		}
	}

	class FakePopup {
		setLngLat = vi.fn(() => this)
		setDOMContent = vi.fn(() => this)
		addTo = vi.fn(() => this)
		remove = vi.fn(() => this)
		constructor() {
			fake.popups.push(this)
		}
	}

	return {
		Map: FakeMap,
		Popup: FakePopup,
		NavigationControl: class {},
		setWorkerUrl: vi.fn(),
	}
})

const trips = [
	aTripSummary({ id: 't1', name: 'Iceland', photoCount: 10 }),
	aTripSummary({ id: 't2', name: 'Norway', photoCount: 5 }),
]

const entries = [
	{ tripId: 't1', points: [{ lat: 64.3, lon: -20.1, name: 'Gullfoss' }, { lat: 63.4, lon: -19.0, name: 'Vik' }] },
	{ tripId: 't2', points: [{ lat: 60.39, lon: 5.32, name: 'Bergen' }, { lat: 60.86, lon: 7.11, name: 'Flåm' }] },
]

describe('TripsOverviewMap', () => {
	beforeEach(() => {
		fake.maps.length = 0
		fake.popups.length = 0
	})

	it('adds solid and dashed line layers plus line legend in Map mode', async () => {
		const wrapper = mount(TripsOverviewMap, {
			props: {
				trips,
				entries,
				loading: false,
				styleUrl: '/style.json',
			},
		})
		await flushPromises()

		const instance = fake.maps[0]!
		instance.handlers.get('load')?.()

		expect(instance.sources.has('trips-overview-lines')).toBe(true)
		expect(instance.sources.has('trips-overview-points')).toBe(true)
		expect(instance.layers.filter((l) => l.type === 'line').map((l) => l.id)).toEqual([
			'trips-overview-lines-solid',
			'trips-overview-lines-dashed',
		])
		expect(instance.layers.filter((l) => l.type === 'circle').map((l) => l.id)).toEqual([
			'trips-overview-points-layer',
		])
		expect(wrapper.find('.trips-overview-map__swatch--solid').exists()).toBe(true)
		expect(wrapper.find('.trips-overview-map__swatch--dashed').exists()).toBe(true)
		wrapper.unmount()
	})

	it('creates only point layers in Summary mode, updates/interacts safely, and shows dot legend only when planned trips exist', async () => {
		const wrapper = mount(TripsOverviewMap, {
			props: {
				summary: true,
				overlayInset: true,
				trips,
				entries,
				activeTripIds: new Set(['t1', 't2']),
				loading: false,
				styleUrl: '/style.json',
			},
		})
		await flushPromises()

		const instance = fake.maps[0]!
		instance.handlers.get('load')?.()

		// No line source or line layers in Summary mode.
		expect(instance.sources.has('trips-overview-lines')).toBe(false)
		expect(instance.sources.has('trips-overview-points')).toBe(true)
		expect(instance.layers.filter((l) => l.type === 'line')).toHaveLength(0)
		expect(instance.layers.map((l) => l.id)).toEqual(['trips-overview-points-layer'])

		// No planned trips -> legend stays hidden.
		expect(wrapper.find('.trips-overview-map__legend').exists()).toBe(false)

		// Hover and click work cleanly with only the points layer registered.
		instance.handlers.get('mouseenter:trips-overview-points-layer')?.()
		instance.handlers.get('mousemove:trips-overview-points-layer')?.({
			lngLat: { lng: 5.32, lat: 60.39 },
			features: [{ properties: { tripId: 't2', stopName: 'Bergen' } }],
		})
		expect(fake.popups[0]!.addTo).toHaveBeenCalledTimes(1)
		instance.handlers.get('mouseleave:trips-overview-points-layer')?.()
		expect(fake.popups[0]!.remove).toHaveBeenCalledTimes(1)

		instance.handlers.get('click:trips-overview-points-layer')?.({
			features: [{ properties: { tripId: 't2' } }],
		})
		expect(wrapper.emitted('openTrip')).toEqual([['t2']])

		// Updating selection and adding a planned trip updates points safely without lines and reveals dot swatches.
		await wrapper.setProps({
			trips: [...trips, aTripSummary({ id: 't3', name: 'Fjord Plan', photoCount: 0 })],
			entries: [...entries, { tripId: 't3', points: [{ lat: 62.47, lon: 6.15, name: 'Ålesund' }] }],
			activeTripIds: new Set(['t2']),
		})
		expect(instance.sources.has('trips-overview-lines')).toBe(false)
		expect(instance.fitBounds).toHaveBeenCalledTimes(1)
		expect(wrapper.find('.trips-overview-map__swatch--dot-solid').exists()).toBe(true)
		expect(wrapper.find('.trips-overview-map__swatch--dot-hollow').exists()).toBe(true)
		expect(wrapper.find('.trips-overview-map__swatch--solid').exists()).toBe(false)
		wrapper.unmount()
	})
})
