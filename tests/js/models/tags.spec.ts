/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'
import { sameTag, similarTags } from '../../../src/models/tags.ts'

describe('tags', () => {
	it('treats tags that differ only in case as one', () => {
		expect(sameTag('Rural', 'rural')).toBe(true)
		expect(sameTag('rural', 'rurales')).toBe(false)
	})

	it('groups tags written alike under the most used one', () => {
		const groups = similarTags([
			{ tag: 'pueblo-bonito', count: 9 },
			{ tag: 'spa', count: 5 },
			{ tag: 'pueblo bonito', count: 3 },
			{ tag: 'Parque Natural', count: 2 },
			{ tag: 'parque_natural', count: 1 },
			{ tag: 'puebló bonito', count: 1 },
		])

		expect(groups).toEqual([
			{ main: { tag: 'pueblo-bonito', count: 9 }, others: [{ tag: 'pueblo bonito', count: 3 }, { tag: 'puebló bonito', count: 1 }] },
			{ main: { tag: 'Parque Natural', count: 2 }, others: [{ tag: 'parque_natural', count: 1 }] },
		])
	})

	it('finds nothing when every tag is written its own way', () => {
		expect(similarTags([{ tag: 'spa', count: 2 }, { tag: 'spas', count: 1 }])).toEqual([])
	})

	it('tells apart tags that differ in an emoji or another sign', () => {
		const tags = ['🍷', '🌊', '★', 'c++', 'c#', 'c', '🍷 vino', 'vino'].map((tag) => ({ tag, count: 1 }))

		expect(similarTags(tags)).toEqual([])
	})
})
