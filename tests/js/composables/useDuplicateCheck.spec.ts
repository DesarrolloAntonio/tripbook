/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Ref } from 'vue'
import type { PlaceSummary } from '../../../src/api/types.ts'

import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, ref } from 'vue'
import { listPlaces } from '../../../src/api/places.ts'
import { DUPLICATE_SEARCH_DEBOUNCE_MS, useDuplicateCheck } from '../../../src/composables/useDuplicateCheck.ts'
import { usePlacesStore } from '../../../src/stores/places.ts'
import { aSummary } from '../fixtures.ts'

vi.mock('../../../src/api/places.ts')

const TOWER = aSummary({ id: 'tower', name: 'Eiffel Tower', latitude: 48.8584, longitude: 2.2945 })

function mountCheck(name: Ref<string>, latitude: Ref<number | null> = ref(null), longitude: Ref<number | null> = ref(null)) {
	let matches: Ref<PlaceSummary[]> | undefined
	mount(defineComponent({
		setup() {
			matches = useDuplicateCheck(name, latitude, longitude).matches
			return () => null
		},
	}))
	return () => matches?.value.map((place) => place.id)
}

async function typingStops(): Promise<void> {
	vi.advanceTimersByTime(DUPLICATE_SEARCH_DEBOUNCE_MS)
	await flushPromises()
}

describe('useDuplicateCheck', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		vi.resetAllMocks()
		vi.useFakeTimers()
		vi.mocked(listPlaces).mockResolvedValue({ items: [TOWER], hiddenNoTravel: 0 })
	})

	afterEach(() => {
		vi.useRealTimers()
	})

	it('searches the places by the name once typing stops', async () => {
		const name = ref('')
		const matches = mountCheck(name)

		name.value = 'eiffel'
		await flushPromises()
		name.value = 'Eiffel tower'
		await flushPromises()
		expect(listPlaces).not.toHaveBeenCalled()
		await typingStops()

		expect(listPlaces).toHaveBeenCalledOnce()
		expect(listPlaces).toHaveBeenCalledWith({ search: 'Eiffel tower' }, expect.any(Number), 0)
		expect(matches()).toEqual(['tower'])
	})

	it('drops a match that is 2 km away once the coordinates are known', async () => {
		const latitude = ref<number | null>(null)
		const longitude = ref<number | null>(null)
		const matches = mountCheck(ref('Eiffel Tower'), latitude, longitude)
		await typingStops()
		expect(matches()).toEqual(['tower'])

		latitude.value = 48.8764
		longitude.value = 2.2945

		expect(matches()).toEqual([])
	})

	it('also finds similar names among the listed places', async () => {
		vi.mocked(listPlaces).mockResolvedValue({ items: [], hiddenNoTravel: 0 })
		usePlacesStore().items = [TOWER]

		const matches = mountCheck(ref('Eiffel Tower Paris'))
		await typingStops()

		expect(matches()).toEqual(['tower'])
	})

	it('does not search without a name', async () => {
		const matches = mountCheck(ref('  '))
		await typingStops()

		expect(listPlaces).not.toHaveBeenCalled()
		expect(matches()).toEqual([])
	})

	it('ignores the answer for a name that was changed meanwhile', async () => {
		let answerFirst: (value: { items: PlaceSummary[], hiddenNoTravel: number }) => void = () => {}
		vi.mocked(listPlaces)
			.mockImplementationOnce(() => new Promise((resolve) => {
				answerFirst = resolve
			}))
			.mockResolvedValueOnce({ items: [], hiddenNoTravel: 0 })
		const name = ref('Tower')
		const matches = mountCheck(name)
		await typingStops()

		name.value = 'Eiffel Tower'
		await flushPromises()
		await typingStops()
		answerFirst({ items: [TOWER], hiddenNoTravel: 0 })
		await flushPromises()

		expect(matches()).toEqual([])
	})
})
