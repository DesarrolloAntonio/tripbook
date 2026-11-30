/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'
import { pickBannerPlaces } from '../../../src/utils/bannerPlace.ts'

const covered = (id: string) => ({ id, coverPhotoId: `photo-${id}` })
const bare = (id: string) => ({ id, coverPhotoId: null })
const ids = (places: { id: string }[]) => places.map((place) => place.id)

/** Keeps the order: Fisher–Yates swaps each item with itself. */
const noShuffle = () => 0.999

describe('pickBannerPlaces', () => {
	it('picks only places that have a cover, up to the count', () => {
		const places = [bare('a'), covered('b'), bare('c'), covered('d'), covered('e')]

		expect(ids(pickBannerPlaces(places, [], 2, noShuffle))).toEqual(['b', 'd'])
	})

	it('keeps the places shown so far, in their order, and fills up with others', () => {
		const places = [covered('a'), covered('b'), covered('c')]

		expect(ids(pickBannerPlaces(places, ['c', 'a'], 3, noShuffle))).toEqual(['c', 'a', 'b'])
	})

	it('drops a shown place that is gone or lost its cover', () => {
		const places = [bare('b'), covered('a')]

		expect(ids(pickBannerPlaces(places, ['gone', 'b', 'a'], 5, noShuffle))).toEqual(['a'])
	})

	it('shuffles the new places', () => {
		const places = [covered('a'), covered('b'), covered('c')]

		expect(ids(pickBannerPlaces(places, [], 3, () => 0))).toEqual(['b', 'c', 'a'])
	})

	it('has nothing to show when no place has a cover', () => {
		expect(pickBannerPlaces([bare('a')], [])).toEqual([])
	})
})
