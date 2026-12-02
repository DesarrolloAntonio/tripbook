/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'
import { readMapColors } from '../../../src/utils/mapColors.ts'

function themed(variables: Record<string, string>) {
	return { getPropertyValue: (name: string) => variables[name] ?? '' }
}

describe('readMapColors', () => {
	it('reads the planned, visited and home colors from the Nextcloud theme', () => {
		const colors = readMapColors(themed({ '--color-primary-element': ' #112233 ', '--color-element-success': '#445566', '--color-element-warning': '#778899' }))

		expect(colors.planned).toBe('#112233')
		expect(colors.visited).toBe('#445566')
		expect(colors.home).toBe('#778899')
	})

	it('falls back for a variable the theme lacks', () => {
		const colors = readMapColors(themed({}))

		expect(colors).toMatchObject({ planned: '#0082c9', visited: '#2d7b41', home: '#a37200', onMarker: '#ffffff' })
		expect(colors.categories).toMatchObject({ red: '#c9302c', teal: '#00796b' })
	})

	it('reads the colors of the custom categories, from the theme where it has them', () => {
		const colors = readMapColors(themed({ '--color-element-error': '#ee0000', '--color-element-success': '#445566' }))

		expect(colors.categories).toMatchObject({ red: '#ee0000', green: '#445566', teal: '#00796b' })
	})
})
