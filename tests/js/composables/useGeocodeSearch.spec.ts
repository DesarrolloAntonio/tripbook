/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent } from 'vue'
import { geocode } from '../../../src/api/geocode.ts'
import { GEOCODE_DEBOUNCE_MS, useGeocodeSearch } from '../../../src/composables/useGeocodeSearch.ts'

vi.mock('@nextcloud/dialogs')
vi.mock('../../../src/api/geocode.ts')

const TOWER = { lat: 48.8584, lon: 2.2945, label: 'Eiffel Tower, Paris, France' }

function mountSearch(asYouType: boolean): ReturnType<typeof useGeocodeSearch> {
	let search: ReturnType<typeof useGeocodeSearch> | undefined
	mount(defineComponent({
		setup() {
			search = useGeocodeSearch(asYouType)
			return () => null
		},
	}))
	return search!
}

describe('useGeocodeSearch', () => {
	beforeEach(() => {
		vi.resetAllMocks()
		vi.useFakeTimers()
		vi.mocked(geocode).mockResolvedValue([TOWER])
	})

	afterEach(() => {
		vi.useRealTimers()
	})

	describe('as you type', () => {
		it('searches once typing stops', async () => {
			const search = mountSearch(true)

			search.type('Eif')
			search.type(' Eiffel ')
			vi.advanceTimersByTime(GEOCODE_DEBOUNCE_MS)
			await flushPromises()

			expect(geocode).toHaveBeenCalledExactlyOnceWith('Eiffel')
			expect(search.results.value).toEqual([TOWER])
		})

		it('does not search for a letter or two', () => {
			const search = mountSearch(true)

			search.type('Ei')
			vi.advanceTimersByTime(GEOCODE_DEBOUNCE_MS)

			expect(geocode).not.toHaveBeenCalled()
		})
	})

	describe('only when asked', () => {
		it('does not search while typing', () => {
			const search = mountSearch(false)

			search.type('Eiffel')
			vi.advanceTimersByTime(GEOCODE_DEBOUNCE_MS)

			expect(geocode).not.toHaveBeenCalled()
		})

		it('searches what was typed at once when submitted', async () => {
			const search = mountSearch(false)

			search.type(' Eiffel ')
			search.submit()
			await flushPromises()

			expect(geocode).toHaveBeenCalledExactlyOnceWith('Eiffel')
			expect(search.results.value).toEqual([TOWER])
		})

		it('does not search for a letter or two', () => {
			const search = mountSearch(false)

			search.type('Ei')
			search.submit()

			expect(geocode).not.toHaveBeenCalled()
		})
	})
})
