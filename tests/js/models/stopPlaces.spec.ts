/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { TripPlaces } from '../../../src/api/types.ts'

import { describe, expect, it } from 'vitest'
import { placeOfStop } from '../../../src/models/stopPlaces.ts'
import { aPlace, aStop } from '../fixtures.ts'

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
