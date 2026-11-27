/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'
import { activeFilterKeys, countPopoverFilters, parsePlaceQuery, samePlaceQuery, toRouteQuery, withoutFilter } from '../../../src/models/placeQuery.ts'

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

	it('lists the active filters but not the sort', () => {
		expect(activeFilterKeys({ sort: 'rating', order: 'desc', tag: 'spa', minRating: 3 })).toEqual(['minRating', 'tag'])
		expect(activeFilterKeys({ sort: 'name' })).toEqual([])
	})

	it('counts the active filters that are chosen in the popover, not the search', () => {
		expect(countPopoverFilters({ search: 'spa', category: 'hotel', maxDriveSeconds: 3600, sort: 'name' })).toBe(2)
		expect(countPopoverFilters({ search: 'spa' })).toBe(0)
	})

	it('removes a filter and keeps the rest', () => {
		expect(withoutFilter({ tag: 'spa', sort: 'name' }, 'tag')).toEqual({ sort: 'name' })
	})

	it('compares queries by value', () => {
		expect(samePlaceQuery({ tag: 'a', minRating: 3 }, { minRating: 3, tag: 'a' })).toBe(true)
		expect(samePlaceQuery({ tag: 'a' }, { tag: 'b' })).toBe(false)
	})
})
