/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'
import { categoryLook } from '../../../src/models/category.ts'
import { placesBounds, placesToGeoJson, pointToGeoJson } from '../../../src/utils/placeGeoJson.ts'
import { aCategory, aSummary } from '../fixtures.ts'

const restaurants = aCategory({ id: 'k1', icon: 'coffee', color: 'brown' })

function lookOf(key: string) {
	return categoryLook(key, key === restaurants.id ? restaurants : undefined)
}

describe('placesToGeoJson', () => {
	it('keeps only the places with coordinates, as longitude/latitude points', () => {
		const collection = placesToGeoJson([
			aSummary({ id: 'a', latitude: 48.8, longitude: 2.3, status: 'visited', category: 'hotel' }),
			aSummary({ id: 'b', latitude: null, longitude: null }),
			aSummary({ id: 'c', latitude: 40, longitude: null }),
		], lookOf)

		expect(collection.features).toEqual([
			{ type: 'Feature', geometry: { type: 'Point', coordinates: [2.3, 48.8] }, properties: { id: 'a', status: 'visited', image: 'hotel' } },
		])
	})

	it('accepts the equator and the prime meridian', () => {
		expect(placesToGeoJson([aSummary({ latitude: 0, longitude: 0 })], lookOf).features).toHaveLength(1)
	})

	it('draws a place of a custom category with its icon and color', () => {
		const [feature] = placesToGeoJson([aSummary({ id: 'a', category: 'k1' })], lookOf).features

		expect(feature?.properties).toEqual({ id: 'a', status: 'planned', image: 'custom-coffee', color: 'brown' })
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
