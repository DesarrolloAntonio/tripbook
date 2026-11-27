/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'
import { isPossibleDuplicate, namesAreSimilar, normalizeName } from '../../../src/utils/duplicates.ts'

const TOWER = { name: 'Eiffel Tower', latitude: 48.8584, longitude: 2.2945 }

describe('normalizeName', () => {
	it('lowercases, strips accents and punctuation and collapses spaces', () => {
		expect(normalizeName('  Café  de   Flore! ')).toBe('cafe de flore')
		expect(normalizeName('Saint-Malo')).toBe('saint malo')
	})
})

describe('namesAreSimilar', () => {
	it.each([
		['Café de Flore', 'cafe de flore!'],
		['Saint-Malo', 'Saint Malo'],
		['St. Peter’s Basilica', 'St Peters Basilica'],
		['Louvre', 'Musée du Louvre'],
		['Musée du Louvre', 'louvre'],
	])('matches %s and %s', (a, b) => {
		expect(namesAreSimilar(a, b)).toBe(true)
	})

	it('does not match different names', () => {
		expect(namesAreSimilar('Eiffel Tower', 'Arc de Triomphe')).toBe(false)
	})

	it('matches a short name only when it is the whole name', () => {
		expect(namesAreSimilar('Spa', 'spa!')).toBe(true)
		expect(namesAreSimilar('Ba', 'Barcelona Cathedral')).toBe(false)
		expect(namesAreSimilar('Bar', 'Barcelona Cathedral')).toBe(true)
	})

	it('does not match a name made only of punctuation', () => {
		expect(namesAreSimilar('!!!', 'Eiffel Tower')).toBe(false)
	})
})

describe('isPossibleDuplicate', () => {
	it('matches an accent and punctuation variant within 1 km', () => {
		const nearby = { name: 'Eiffel-Tówer', latitude: 48.8590, longitude: 2.2950 }

		expect(isPossibleDuplicate(TOWER, nearby)).toBe(true)
	})

	it('does not match the same name 2 km away', () => {
		const away = { name: 'Eiffel Tower', latitude: 48.8764, longitude: 2.2945 }

		expect(isPossibleDuplicate(TOWER, away)).toBe(false)
	})

	it('matches by name alone while the new place has no coordinates', () => {
		expect(isPossibleDuplicate(TOWER, { name: 'eiffel tower', latitude: null, longitude: null })).toBe(true)
	})

	it('does not match an existing place without coordinates when the new one has them', () => {
		const unlocated = { ...TOWER, latitude: null, longitude: null }

		expect(isPossibleDuplicate(unlocated, TOWER)).toBe(false)
	})

	it('does not match a different name nearby', () => {
		expect(isPossibleDuplicate(TOWER, { name: 'Champ de Mars', latitude: 48.8556, longitude: 2.2986 })).toBe(false)
	})
})
