/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'
import { googleMapsUrl, openStreetMapUrl } from '../../../src/utils/mapLinks.ts'

describe('map links', () => {
	it('points OpenStreetMap at the place with a marker', () => {
		expect(openStreetMapUrl(48.8584, 2.2945))
			.toBe('https://www.openstreetmap.org/?mlat=48.8584&mlon=2.2945#map=15/48.8584/2.2945')
	})

	it('searches Google Maps for the coordinates', () => {
		expect(googleMapsUrl(48.8584, -2.2945))
			.toBe('https://www.google.com/maps/search/?api=1&query=48.8584,-2.2945')
	})
})
