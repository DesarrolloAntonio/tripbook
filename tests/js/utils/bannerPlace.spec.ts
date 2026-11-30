/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'
import { pickBannerPlace } from '../../../src/utils/bannerPlace.ts'

const covered = (id: string) => ({ id, coverPhotoId: `photo-${id}` })
const bare = (id: string) => ({ id, coverPhotoId: null })

describe('pickBannerPlace', () => {
	it('picks among the places that have a cover', () => {
		const places = [bare('a'), covered('b'), bare('c'), covered('d')]

		expect(pickBannerPlace(places, undefined, () => 0)?.id).toBe('b')
		expect(pickBannerPlace(places, undefined, () => 0.99)?.id).toBe('d')
	})

	it('keeps the current place while it is listed with a cover', () => {
		const places = [covered('a'), covered('b')]

		expect(pickBannerPlace(places, 'b', () => 0)?.id).toBe('b')
	})

	it('picks again when the current place is gone or lost its cover', () => {
		expect(pickBannerPlace([covered('a')], 'gone', () => 0)?.id).toBe('a')
		expect(pickBannerPlace([bare('b'), covered('a')], 'b', () => 0)?.id).toBe('a')
	})

	it('has nothing to show when no place has a cover', () => {
		expect(pickBannerPlace([bare('a')], undefined)).toBeUndefined()
		expect(pickBannerPlace([], undefined)).toBeUndefined()
	})
})
