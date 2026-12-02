/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'
import { isCategoryKey } from '../../../src/models/category.ts'
import { categoryFilterOptions, categoryOptions } from '../../../src/models/filterOptions.ts'
import { parsePlaceQuery } from '../../../src/models/placeQuery.ts'
import { aCategory } from '../fixtures.ts'

const ID = '019a7c1e-6000-7000-8000-000000000001'

describe('category choices', () => {
	it('offers the built-in categories first, then the user\'s own with their icons', () => {
		const options = categoryOptions([aCategory({ id: ID, name: 'Restaurants' })])

		expect(options.map((option) => option.label)).toEqual(['General', 'Place', 'Hotel', 'Tour', 'Route', 'Restaurants'])
		expect(options.at(-1)).toMatchObject({ value: ID, look: { color: 'red', builtIn: false } })
		expect(categoryFilterOptions([]).map((option) => option.label)).toEqual(['General', 'Places', 'Hotels', 'Tours', 'Routes'])
	})

	it('takes a built-in category or a category id from the URL, nothing else', () => {
		expect(isCategoryKey('hotel')).toBe(true)
		expect(isCategoryKey(ID)).toBe(true)
		expect(parsePlaceQuery({ category: ID }).category).toBe(ID)
		expect(parsePlaceQuery({ category: 'hotels' }).category).toBeUndefined()
		expect(parsePlaceQuery({ category: ID.toUpperCase() }).category).toBeUndefined()
	})
})
