/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'
import { placesBounds, placesToGeoJson, pointToGeoJson } from '../../../src/utils/placeGeoJson.ts'
import { aSummary } from '../fixtures.ts'

describe('placesToGeoJson', () => {
	it('keeps only the places with coordinates, as longitude/latitude points', () => {
		const collection = placesToGeoJson([
			aSummary({ id: 'a', latitude: 48.8, longitude: 2.3, status: 'visited', category: 'hotel' }),
			aSummary({ id: 'b', latitude: null, longitude: null }),
			aSummary({ id: 'c', latitude: 40, longitude: null }),
		])

		expect(collection.features).toEqual([
			{ type: 'Feature', geometry: { type: 'Point', coordinates: [2.3, 48.8] }, properties: { id: 'a', status: 'visited', category: 'hotel' } },
		])
	})

	it('accepts the equator and the prime meridian', () => {
		expect(placesToGeoJson([aSummary({ latitude: 0, longitude: 0 })]).features).toHaveLength(1)
	})
})

describe('pointToGeoJson', () => {
	it('is empty without a point', () => {
		expect(pointToGeoJson(undefined).features).toEqual([])
	})

	it('puts longitude first', () => {
		expect(pointToGeoJson({ lat: 40, lon: -3 }).features[0]?.geometry.coordinates).toEqual([-3, 40])
	})
})

describe('placesBounds', () => {
	it('is the box around the places with coordinates', () => {
		const bounds = placesBounds([
			aSummary({ latitude: 40, longitude: -3 }),
			aSummary({ latitude: 48, longitude: 2 }),
			aSummary({ latitude: null, longitude: null }),
		])

		expect(bounds).toEqual([-3, 40, 2, 48])
	})

	it('is null when no place has coordinates', () => {
		expect(placesBounds([aSummary({ latitude: null, longitude: null })])).toBeNull()
	})
})
