/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { destroyWidget, isWidgetRegistered, renderWidget } from '@nextcloud/vue/functions/registerReference'
import { describe, expect, it } from 'vitest'
import { PLACE_REFERENCE_TYPE } from '../../src/reference/placeReference.ts'

import '../../src/reference.ts'

const aReference = () => ({ id: 'x', name: 'Hotel Sol', category: 'hotel', categoryLabel: 'Hotel', status: 'planned', locationText: null, rating: null, coverUrl: null, driveTime: null, url: 'https://cloud.example.org/p' })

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
})
