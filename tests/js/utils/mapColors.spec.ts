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
	it('reads the planned and visited colors from the Nextcloud theme', () => {
		const colors = readMapColors(themed({ '--color-primary-element': ' #112233 ', '--color-success': '#445566' }))

		expect(colors.planned).toBe('#112233')
		expect(colors.visited).toBe('#445566')
	})

	it('falls back for a variable the theme lacks', () => {
		const colors = readMapColors(themed({}))

		expect(colors.planned).toMatch(/^#/)
		expect(colors.home).not.toBe(colors.planned)
	})
})
