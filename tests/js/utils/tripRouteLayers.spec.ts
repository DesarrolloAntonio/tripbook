/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'
import { ROUTE_SOURCE, routeLayers, routeToGeoJson } from '../../../src/utils/tripRouteLayers.ts'

const colors = { planned: '#0082c9', visited: '#2d7b41', home: '#a37200', onMarker: '#ffffff', categories: {} }

describe('routeToGeoJson', () => {
	it('makes a line of each stretch, telling its kind', () => {
		const route = {
			distanceM: 5000,
			segments: [
				{ kind: 'road' as const, coordinates: [[-20.3, 64.3], [-20.1, 64.4]] as [number, number][] },
				{ kind: 'straight' as const, coordinates: [[-20.1, 64.4], [2.3, 48.8]] as [number, number][] },
			],
		}

		expect(routeToGeoJson(route).features).toEqual([
			{ type: 'Feature', geometry: { type: 'LineString', coordinates: [[-20.3, 64.3], [-20.1, 64.4]] }, properties: { kind: 'road' } },
			{ type: 'Feature', geometry: { type: 'LineString', coordinates: [[-20.1, 64.4], [2.3, 48.8]] }, properties: { kind: 'straight' } },
		])
	})
})

describe('routeLayers', () => {
	it('draws the roads solid and the straight legs dashed, in the color of the theme', () => {
		const [road, straight] = routeLayers(colors)

		expect(road).toMatchObject({ source: ROUTE_SOURCE, filter: ['==', ['get', 'kind'], 'road'], paint: { 'line-color': '#0082c9' } })
		expect(road).not.toHaveProperty('paint.line-dasharray')
		expect(straight).toMatchObject({ filter: ['==', ['get', 'kind'], 'straight'], paint: { 'line-dasharray': [1, 2] } })
	})
})
