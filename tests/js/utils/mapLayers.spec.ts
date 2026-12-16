/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it, vi } from 'vitest'
import { BUILT_IN_CATEGORIES } from '../../../src/api/types.ts'
import { addCategoryIcons, CATEGORY_ICON_PATHS, CUSTOM_CATEGORY_ICONS, customIconImage, MARKER_ICON_SIZE } from '../../../src/utils/categoryIcons.ts'
import { CLUSTER_COUNT_LAYER, CLUSTER_LAYER, CLUSTER_TEXT_COLOR, HOME_LAYER, mapLayers, POINT_ICON_LAYER, POINT_LAYER, POINT_VISITED_RING_LAYER } from '../../../src/utils/mapLayers.ts'

const COLORS = { planned: '#111111', visited: '#222222', home: '#333333', cluster: '#444444', onMarker: '#ffffff', categories: { red: '#aa0000', teal: '#00aaaa' } }

describe('mapLayers', () => {
	const layers = mapLayers(COLORS)
	const ids = layers.map((layer) => layer.id)

	it('has unique layer ids', () => {
		expect(new Set(ids).size).toBe(ids.length)
	})

	it('draws the category icon above the circle of a single place', () => {
		const icons = layers.find((layer) => layer.id === POINT_ICON_LAYER)

		expect(icons).toMatchObject({ type: 'symbol', layout: { 'icon-image': ['get', 'image'] } })
		expect(ids.indexOf(POINT_ICON_LAYER)).toBeGreaterThan(ids.indexOf(POINT_LAYER))
	})

	it('colors a place by the color of its custom category, else by its status', () => {
		const circle = layers.find((layer) => layer.id === POINT_LAYER)

		expect(circle).toMatchObject({
			paint: { 'circle-color': ['match', ['get', 'color'], 'red', '#aa0000', 'teal', '#00aaaa', ['match', ['get', 'status'], 'visited', '#222222', '#111111']] },
		})
	})

	it('draws a visited ring around every visited place regardless of custom category color', () => {
		const ring = layers.find((layer) => layer.id === POINT_VISITED_RING_LAYER)

		expect(ring).toMatchObject({
			type: 'circle',
			filter: ['all', ['!', ['has', 'point_count']], ['==', ['get', 'status'], 'visited']],
			paint: { 'circle-stroke-color': '#222222' },
		})
	})

	it('keeps clusters and the home apart, with a neutral cluster color and white count label', () => {
		expect(layers.find((layer) => layer.id === CLUSTER_LAYER)).toMatchObject({ filter: ['has', 'point_count'], paint: { 'circle-color': '#444444' } })
		expect(layers.find((layer) => layer.id === CLUSTER_COUNT_LAYER)).toMatchObject({ paint: { 'text-color': CLUSTER_TEXT_COLOR } })
		expect(layers.find((layer) => layer.id === HOME_LAYER)).toMatchObject({ source: 'home', paint: { 'circle-color': '#333333' } })
	})
})

describe('category icons', () => {
	it('has an icon path for every category', () => {
		for (const category of BUILT_IN_CATEGORIES) {
			expect(CATEGORY_ICON_PATHS[category]).not.toBe('')
		}
	})

	it('registers one image per built-in category and per custom icon', () => {
		vi.stubGlobal('Path2D', class {})
		const image = { width: 14, height: 14 } as ImageData
		const context = { scale: vi.fn(), fill: vi.fn(), getImageData: vi.fn(() => image), fillStyle: '' }
		vi.spyOn(HTMLCanvasElement.prototype, 'getContext').mockReturnValue(context as unknown as CanvasRenderingContext2D)
		const map = { addImage: vi.fn(), hasImage: vi.fn(() => false), setMissingStyleImageResolver: vi.fn() }

		addCategoryIcons(map, '#ffffff')

		expect(map.addImage.mock.calls.map(([name]) => name)).toEqual([...BUILT_IN_CATEGORIES, ...CUSTOM_CATEGORY_ICONS.map(customIconImage)])
		expect(context.fillStyle).toBe('#ffffff')
		vi.unstubAllGlobals()
	})

	it('draws the icons for the pixel density of the screen', () => {
		vi.stubGlobal('Path2D', class {})
		const context = { scale: vi.fn(), fill: vi.fn(), getImageData: vi.fn(() => ({}) as ImageData), fillStyle: '' }
		vi.spyOn(HTMLCanvasElement.prototype, 'getContext').mockReturnValue(context as unknown as CanvasRenderingContext2D)
		const map = { addImage: vi.fn(), hasImage: vi.fn(() => false), setMissingStyleImageResolver: vi.fn() }

		addCategoryIcons(map, '#ffffff', 2)

		expect(context.getImageData).toHaveBeenCalledWith(0, 0, MARKER_ICON_SIZE * 2, MARKER_ICON_SIZE * 2)
		expect(map.addImage).toHaveBeenCalledWith('general', expect.anything(), { pixelRatio: 2 })
		vi.unstubAllGlobals()
	})

	it('draws an emoji icon when a marker first asks for it', () => {
		vi.stubGlobal('Path2D', class {})
		const context = { scale: vi.fn(), fill: vi.fn(), fillText: vi.fn(), getImageData: vi.fn(() => ({}) as ImageData), fillStyle: '', font: '', textAlign: '', textBaseline: '' }
		vi.spyOn(HTMLCanvasElement.prototype, 'getContext').mockReturnValue(context as unknown as CanvasRenderingContext2D)
		const map = { addImage: vi.fn(), hasImage: vi.fn(() => false), setMissingStyleImageResolver: vi.fn() }
		addCategoryIcons(map, '#ffffff', 1)
		const [resolve] = map.setMissingStyleImageResolver.mock.calls[0] as [(id: string) => void]
		map.addImage.mockClear()

		resolve(customIconImage('🍷'))
		resolve('some-other-image')

		expect(context.fillText).toHaveBeenCalledWith('🍷', MARKER_ICON_SIZE / 2, MARKER_ICON_SIZE / 2)
		expect(map.addImage).toHaveBeenCalledTimes(1)
		expect(map.addImage).toHaveBeenCalledWith('emoji-🍷', expect.anything(), { pixelRatio: 1 })
		vi.unstubAllGlobals()
	})
})
