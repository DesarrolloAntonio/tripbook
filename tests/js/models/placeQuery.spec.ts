/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'
import { parsePlaceQuery, samePlaceQuery, toRouteQuery } from '../../../src/models/placeQuery.ts'

describe('placeQuery', () => {
	it('parses every filter', () => {
		const query = parsePlaceQuery({
			search: 'lake',
			category: 'route',
			status: 'visited',
			tag: 'views',
			collection: 'c1',
			minRating: '4',
			maxDrive: '3600',
			sort: 'rating',
			order: 'asc',
		})

		expect(query).toEqual({
			search: 'lake',
			category: 'route',
			status: 'visited',
			tag: 'views',
			collection: 'c1',
			minRating: 4,
			maxDriveSeconds: 3600,
			sort: 'rating',
			order: 'asc',
		})
	})

	it('drops invalid and empty values', () => {
		const query = parsePlaceQuery({
			search: '',
			category: 'museum',
			status: ['visited', 'planned'],
			minRating: '9',
			maxDrive: '-5',
			sort: 'random',
			order: 'up',
		})

		expect(query).toEqual({})
	})

	it('omits unset filters from the URL', () => {
		expect(toRouteQuery({ status: 'planned' })).toEqual({ status: 'planned' })
	})

	it('compares queries by value', () => {
		expect(samePlaceQuery({ tag: 'a', minRating: 3 }, { minRating: 3, tag: 'a' })).toBe(true)
		expect(samePlaceQuery({ tag: 'a' }, { tag: 'b' })).toBe(false)
	})
})
