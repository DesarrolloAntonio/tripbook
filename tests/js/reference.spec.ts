/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { destroyWidget, isWidgetRegistered, renderWidget } from '@nextcloud/vue/functions/registerReference'
import { describe, expect, it } from 'vitest'
import { PLACE_REFERENCE_TYPE } from '../../src/reference/placeReference.ts'
import { TRIP_REFERENCE_TYPE } from '../../src/reference/tripReference.ts'

import '../../src/reference.ts'

const aReference = () => ({ name: 'Hotel Sol', category: 'hotel', locationText: null, rating: null, coverUrl: null, driveTime: null, url: 'https://cloud.example.org/p' })
const aTripReference = () => ({ name: 'Iceland', dateRange: '2026-08-12 – 2026-08-19', stopCount: 2, photoCount: 10, planned: false, coverUrl: null, url: 'https://cloud.example.org/t' })

describe('reference entry', () => {
	it('registers the place widget, which renders the card and cleans up', () => {
		expect(isWidgetRegistered(PLACE_REFERENCE_TYPE)).toBe(true)
		const el = document.createElement('div')

		renderWidget(el, {
			richObjectType: PLACE_REFERENCE_TYPE,
			richObject: aReference() as unknown as Parameters<typeof renderWidget>[1]['richObject'],
			openGraphObject: { id: 'x', name: 'Hotel Sol', description: null, thumb: null, link: 'https://cloud.example.org/p' },
			accessible: true,
			interactive: false,
		})
		expect(el.querySelector('a')?.textContent).toContain('Hotel Sol')

		destroyWidget(PLACE_REFERENCE_TYPE, el)
		expect(el.querySelector('a')).toBeNull()
	})

	it('registers the trip widget, which renders the card and cleans up', () => {
		expect(isWidgetRegistered(TRIP_REFERENCE_TYPE)).toBe(true)
		const el = document.createElement('div')

		renderWidget(el, {
			richObjectType: TRIP_REFERENCE_TYPE,
			richObject: aTripReference() as unknown as Parameters<typeof renderWidget>[1]['richObject'],
			openGraphObject: { id: 't', name: 'Iceland', description: null, thumb: null, link: 'https://cloud.example.org/t' },
			accessible: true,
			interactive: false,
		})
		expect(el.querySelector('a')?.textContent).toContain('Iceland')
		expect(el.querySelector('a')?.textContent).toContain('2 stops · 10 photos')

		destroyWidget(TRIP_REFERENCE_TYPE, el)
		expect(el.querySelector('a')).toBeNull()
	})
})
