/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { ref } from 'vue'
import { getPlace, updatePlace } from '../../../src/api/places.ts'
import { usePlaceSidebar } from '../../../src/composables/usePlaceSidebar.ts'
import { aPlace } from '../fixtures.ts'

vi.mock('../../../src/api/places.ts')
vi.mock('../../../src/stores/stats.ts', () => ({ useStatsStore: () => ({ reload: vi.fn() }) }))
vi.mock('../../../src/stores/tags.ts', () => ({ useTagsStore: () => ({ reload: vi.fn() }) }))
vi.mock('../../../src/composables/usePlaceNavigation.ts', () => ({ usePlaceNavigation: () => ({ showList: vi.fn() }) }))
vi.mock('../../../src/composables/usePlaceDeletion.ts', () => ({ usePlaceDeletion: () => ({ deletePlace: vi.fn() }) }))

describe('usePlaceSidebar', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		vi.resetAllMocks()
		vi.mocked(getPlace).mockImplementation(async (id) => aPlace({ id, version: 1 }))
	})

	it('saves a queued change to the place it was made on, whatever place is shown by then', async () => {
		const first = Promise.withResolvers<ReturnType<typeof aPlace>>()
		vi.mocked(updatePlace)
			.mockReturnValueOnce(first.promise)
			.mockImplementation(async (id, fields, version) => aPlace({ id, ...fields, version: version + 1 }))
		const placeId = ref('p1')
		const { save } = usePlaceSidebar(placeId)
		await flushPromises()

		void save({ name: 'One' })
		const queued = save({ rating: 5 })
		placeId.value = 'p2'
		await flushPromises()
		first.resolve(aPlace({ id: 'p1', name: 'One', version: 2 }))
		await queued

		expect(vi.mocked(updatePlace).mock.calls).toEqual([
			['p1', { name: 'One' }, 1],
			['p1', { rating: 5 }, 2],
		])
	})
})
