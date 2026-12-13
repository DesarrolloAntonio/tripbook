/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, ref } from 'vue'
import { useMapLibreMap } from '../../../src/composables/useMapLibreMap.ts'

const instances: FakeMap[] = []
const loadMapLibreMock = vi.fn()
const ignoreMissingMock = vi.fn()

class FakeMap {
	handlers = new Map<string, (...args: unknown[]) => void>()
	controls: unknown[] = []
	removed = false
	canvas = { style: { cursor: '' } }
	options: Record<string, unknown>

	constructor(options: Record<string, unknown>) {
		this.options = options
		instances.push(this)
	}

	addControl(control: unknown, position: string) {
		this.controls.push({ control, position })
	}

	on(event: string, handler: (...args: unknown[]) => void) {
		this.handlers.set(event, handler)
	}

	getCanvas() {
		return this.canvas
	}

	remove() {
		this.removed = true
	}
}

class FakeNavControl {
	options: unknown
	constructor(options: unknown) {
		this.options = options
	}
}

vi.mock('../../../src/utils/loadMapLibre.ts', () => ({
	loadMapLibre: () => loadMapLibreMock(),
	ignoreMissingStyleImages: (map: unknown) => ignoreMissingMock(map),
}))

describe('useMapLibreMap', () => {
	beforeEach(() => {
		instances.length = 0
		loadMapLibreMock.mockReset()
		ignoreMissingMock.mockReset()
		loadMapLibreMock.mockResolvedValue({ Map: FakeMap, NavigationControl: FakeNavControl })
	})

	it('creates the map when the container appears, runs hooks, updates cursor, and removes it on unmount', async () => {
		const onCreated = vi.fn()
		const onLoad = vi.fn()
		const onCleanup = vi.fn()
		let api!: ReturnType<typeof useMapLibreMap>

		const Host = defineComponent({
			setup() {
				const container = ref<HTMLElement | null>(null)
				api = useMapLibreMap({
					container,
					createOptions: () => ({ style: '/style.json' }),
					navigation: 'top-right',
					onCreated,
					onLoad,
					onCleanup,
				})
				return { container }
			},
			template: '<div ref="container" />',
		})

		const wrapper = mount(Host)
		await flushPromises()

		expect(instances).toHaveLength(1)
		const instance = instances[0]!
		expect(ignoreMissingMock).toHaveBeenCalledWith(instance)
		expect(instance.controls).toHaveLength(1)
		expect(onCreated).toHaveBeenCalledTimes(1)

		instance.handlers.get('load')?.()
		expect(onLoad).toHaveBeenCalledTimes(1)

		api.setCursor('pointer')
		expect(instance.canvas.style.cursor).toBe('pointer')

		wrapper.unmount()
		expect(onCleanup).toHaveBeenCalledTimes(1)
		expect(instance.removed).toBe(true)
	})

	it('marks the map unavailable and reports errors when loading MapLibre fails', async () => {
		const boom = new Error('no webgl')
		loadMapLibreMock.mockRejectedValue(boom)
		const onError = vi.fn()
		let api!: ReturnType<typeof useMapLibreMap>

		const Host = defineComponent({
			setup() {
				const container = ref<HTMLElement | null>(null)
				api = useMapLibreMap({
					container,
					createOptions: () => ({ style: '/style.json' }),
					onError,
				})
				return { container }
			},
			template: '<div ref="container" />',
		})

		const wrapper = mount(Host)
		await flushPromises()

		expect(api.unavailable.value).toBe(true)
		expect(onError).toHaveBeenCalledWith(boom)
		wrapper.unmount()
	})
})
