/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'
import { matchRadiusError } from '../../../src/models/matchRadius.ts'

describe('matchRadiusError', () => {
	it.each(['50', '300', '5000'])('takes %s metres', (typed) => {
		expect(matchRadiusError(typed)).toBeNull()
	})

	it.each(['', ' ', '49', '5001', '300.5', 'near'])('refuses "%s" and tells the limits', (typed) => {
		expect(matchRadiusError(typed)).toBe('Enter a whole number between 50 and 5000')
	})
})
