/*!
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'
import { activeFilterKeys, countPopoverFilters, parsePlaceQuery, samePlaceQuery, toRouteQuery, withoutFilter } from '../../../src/models/placeQuery.ts'

describe('placeQuery', () => {
	it('parses every filter, including single and multiple tags', () => {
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
			tags: ['views'],
			collection: 'c1',
			minRating: 4,
			maxDriveSeconds: 3600,
			sort: 'rating',
			order: 'asc',
		})

		expect(parsePlaceQuery({ tag: ['views', 'VIEWS', '', 'family'] })).toEqual({
			tags: ['views', 'family'],
		})
	})

	it('drops invalid and empty values', () => {
		const query = parsePlaceQuery({
			search: '',
			category: 'museum',
			status: ['visited', 'planned'],
			tag: ['', null],
			minRating: '9',
			maxDrive: '-5',
			sort: 'random',
			order: 'up',
		})

		expect(query).toEqual({})
	})

	it('omits unset filters and serializes single or multiple tags cleanly', () => {
		expect(toRouteQuery({ status: 'planned' })).toEqual({ status: 'planned' })
		expect(toRouteQuery({ tags: ['spa'] })).toEqual({ tag: 'spa' })
		expect(toRouteQuery({ tags: ['spa', 'kids'] })).toEqual({ tag: ['spa', 'kids'] })
		expect(toRouteQuery({ tags: [] })).toEqual({})
	})

	it('lists the active filters but not the sort', () => {
		expect(activeFilterKeys({ sort: 'rating', order: 'desc', tags: ['spa'], minRating: 3 })).toEqual(['minRating', 'tags'])
		expect(activeFilterKeys({ sort: 'name', tags: [] })).toEqual([])
	})

	it('counts the active filters that are chosen in the popover, counting each tag, not the search', () => {
		expect(countPopoverFilters({ search: 'spa', category: 'hotel', maxDriveSeconds: 3600, sort: 'name' })).toBe(2)
		expect(countPopoverFilters({ search: 'spa', tags: ['beach', 'kids'] })).toBe(2)
		expect(countPopoverFilters({ search: 'spa' })).toBe(0)
	})

	it('removes a single tag or an entire filter and keeps the rest', () => {
		expect(withoutFilter({ tags: ['spa', 'kids'], sort: 'name' }, 'tags', 'SPA')).toEqual({ tags: ['kids'], sort: 'name' })
		expect(withoutFilter({ tags: ['spa'], sort: 'name' }, 'tags', 'spa')).toEqual({ tags: undefined, sort: 'name' })
		expect(withoutFilter({ tags: ['spa', 'kids'], sort: 'name' }, 'tags')).toEqual({ tags: undefined, sort: 'name' })
	})

	it('compares queries by value regardless of key or tag order', () => {
		expect(samePlaceQuery({ tags: ['a', 'b'], minRating: 3 }, { minRating: 3, tags: ['b', 'a'] })).toBe(true)
		expect(samePlaceQuery({ tags: ['a'] }, { tags: ['b'] })).toBe(false)
	})
})
