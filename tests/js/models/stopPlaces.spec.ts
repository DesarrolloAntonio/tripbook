/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { TripPlaces } from '../../../src/api/types.ts'

import { describe, expect, it } from 'vitest'
import { draftOfStop, placeOfStop } from '../../../src/models/stopPlaces.ts'
import { stopsOf } from '../../../src/models/tripStops.ts'
import { aPlace, aStop, aTripPhoto } from '../fixtures.ts'

const geysir = aPlace({ id: 'geysir', name: 'Geysir' })
const places: TripPlaces = { places: [geysir], suggestions: [{ stopId: 's1', placeId: 'geysir' }] }

describe('placeOfStop', () => {
	it('suggests for an undecided stop the place the server found near it', () => {
		expect(placeOfStop(aStop({ id: 's1' }), places)).toEqual({ kind: 'suggested', place: geysir })
		expect(placeOfStop(aStop({ id: 's2' }), places)).toBeNull()
	})

	it('is the place the stop was confirmed at', () => {
		expect(placeOfStop(aStop({ id: 's2', placeId: 'geysir', match: 'confirmed' }), places)).toEqual({ kind: 'confirmed', place: geysir })
	})

	it('is none for a stop the user said was not at the place, also when it is suggested', () => {
		expect(placeOfStop(aStop({ id: 's1', placeId: 'geysir', match: 'rejected' }), places)).toBeNull()
	})

	it('is none while the places of the trip are not known, or when the place is not among them', () => {
		expect(placeOfStop(aStop({ id: 's1' }), null)).toBeNull()
		expect(placeOfStop(aStop({ id: 's2', placeId: 'gone', match: 'confirmed' }), places)).toBeNull()
	})
})

describe('draftOfStop', () => {
	it('starts a place with the name of the stop, where it was, and as visited', () => {
		const [stop] = stopsOf([aStop({ id: 's1', name: 'Geysir' })], [
			aTripPhoto({ id: 'a', stopId: 's1', latitude: 64.31041234, longitude: -20.30241234 }),
			aTripPhoto({ id: 'b', stopId: 's1', latitude: 64.31061234, longitude: -20.30261234 }),
		])

		expect(draftOfStop(stop!)).toEqual({ name: 'Geysir', status: 'visited', latitude: 64.310512, longitude: -20.302512 })
	})

	it('leaves the name and the position to the user when the stop has none', () => {
		const [stop] = stopsOf([aStop({ id: 's1' })], [aTripPhoto({ id: 'a', stopId: 's1' })])

		expect(draftOfStop(stop!)).toEqual({ name: '', status: 'visited' })
	})
})
