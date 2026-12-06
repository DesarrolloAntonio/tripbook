/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'
import { photosBounds, photosToGeoJson } from '../../../src/utils/tripMapData.ts'
import { aTripPhoto } from '../fixtures.ts'

const reykjavik = aTripPhoto({ id: 'a', latitude: 64.1355, longitude: -21.8954 })
const vik = aTripPhoto({ id: 'b', latitude: 63.4186, longitude: -19.006 })
const unlocated = aTripPhoto({ id: 'c' })
const hidden = aTripPhoto({ id: 'd', latitude: 60, longitude: -30, hidden: true })

describe('photosToGeoJson', () => {
	it('places the visible located photos, longitude first', () => {
		expect(photosToGeoJson([reykjavik, unlocated, hidden])).toEqual({
			type: 'FeatureCollection',
			features: [{ type: 'Feature', geometry: { type: 'Point', coordinates: [-21.8954, 64.1355] }, properties: { id: 'a' } }],
		})
	})
})

describe('photosBounds', () => {
	it('boxes the visible located photos', () => {
		expect(photosBounds([reykjavik, vik, unlocated, hidden])).toEqual([-21.8954, 63.4186, -19.006, 64.1355])
	})

	it('has no box without located photos', () => {
		expect(photosBounds([unlocated, hidden])).toBeNull()
	})
})
