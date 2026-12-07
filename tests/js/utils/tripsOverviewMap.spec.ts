/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'
import { buildOverviewGeoJson, TRIP_MAP_PALETTE } from '../../../src/utils/tripsOverviewMap.ts'
import { aTripSummary } from '../fixtures.ts'

describe('buildOverviewGeoJson', () => {
	it('builds lines, points and bounds for visible located trips', () => {
		const trips = [
			aTripSummary({ id: 't1', name: 'Iceland', photoCount: 10 }),
			aTripSummary({ id: 't2', name: 'Alps', photoCount: 0 }),
			aTripSummary({ id: 't3', name: 'Draft', photoCount: 0 }),
		]
		const entries = [
			{
				tripId: 't1',
				points: [
					{ lat: 64.3, lon: -20.1, name: 'Gullfoss' },
					{ lat: 63.4, lon: -19.0, name: 'Vik' },
				],
			},
			{
				tripId: 't2',
				points: [
					{ lat: 47.8, lon: 13.0, name: 'Salzburg' },
				],
			},
		]

		const data = buildOverviewGeoJson(trips, entries)

		expect(data.tripCount).toBe(2)
		expect(data.lines.features).toHaveLength(1)
		expect(data.lines.features[0]?.properties).toMatchObject({ tripId: 't1', planned: false, color: TRIP_MAP_PALETTE[0] })
		expect(data.points.features).toHaveLength(3)
		expect(data.points.features[2]?.properties).toMatchObject({ tripId: 't2', planned: true, stopName: 'Salzburg', color: TRIP_MAP_PALETTE[1] })
		expect(data.bounds).toEqual([[-20.1, 47.8], [13.0, 64.3]])
	})

	it('returns null bounds when no visible trip has coordinates', () => {
		const data = buildOverviewGeoJson([aTripSummary({ id: 't1' })], [])
		expect(data.tripCount).toBe(0)
		expect(data.bounds).toBeNull()
	})
})
