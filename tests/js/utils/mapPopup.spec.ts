/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'
import { buildPopupContent } from '../../../src/utils/mapPopup.ts'

describe('buildPopupContent', () => {
	it('shows the cover, the name and the detail', () => {
		const content = buildPopupContent({ name: 'Eiffel Tower', detail: '2 h · 130 km', coverUrl: '/cover.jpg' })

		expect(content.querySelector('img')?.getAttribute('src')).toBe('/cover.jpg')
		expect(content.querySelector('.map-popup__name')?.textContent).toBe('Eiffel Tower')
		expect(content.querySelector('.map-popup__detail')?.textContent).toBe('2 h · 130 km')
	})

	it('leaves out what a place does not have', () => {
		const content = buildPopupContent({ name: 'Eiffel Tower', detail: null, coverUrl: null })

		expect(content.querySelector('img')).toBeNull()
		expect(content.querySelector('.map-popup__detail')).toBeNull()
		expect(content.textContent).toBe('Eiffel Tower')
	})

	it('never interprets the text as HTML', () => {
		const content = buildPopupContent({ name: '<img src=x onerror=alert(1)>', detail: '<b>soon</b>', coverUrl: null })

		expect(content.querySelector('img')).toBeNull()
		expect(content.querySelector('b')).toBeNull()
		expect(content.textContent).toBe('<img src=x onerror=alert(1)><b>soon</b>')
	})
})
