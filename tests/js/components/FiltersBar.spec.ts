/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { PlaceFilter } from '../../../src/api/places.ts'

import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import FiltersBar from '../../../src/components/FiltersBar.vue'
import FiltersPopover from '../../../src/components/FiltersPopover.vue'
import { listTags } from '../../../src/api/tags.ts'

vi.mock('../../../src/api/tags.ts')

const SEARCH_DEBOUNCE_MS = 300

interface BarProps {
	filter?: PlaceFilter
	homeSet?: boolean
	hiddenNoTravel?: number
}

function mountBar({ filter = {}, homeSet = true, hiddenNoTravel = 0 }: BarProps = {}) {
	return mount(FiltersBar, { props: { filter, homeSet, hiddenNoTravel } })
}

describe('FiltersBar', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		vi.mocked(listTags).mockResolvedValue([])
	})

	afterEach(() => {
		vi.useRealTimers()
	})

	it('shows the search, the filters button and the sort on one row', async () => {
		const wrapper = mountBar()
		await flushPromises()

		const row = wrapper.find('.filters-bar__row')
		expect(row.find('input[type="text"]').exists()).toBe(true)
		expect(row.text()).toContain('Filters')
		expect(row.text()).toContain('Sort by')
	})

	it('offers the drive time sort only when a home is set', async () => {
		const withHome = mountBar({ homeSet: true })
		const withoutHome = mountBar({ homeSet: false })
		await flushPromises()

		expect(withHome.findComponent({ name: 'NcSelect' }).props('options')).toContainEqual({ value: 'travel', label: 'Drive time' })
		expect(withoutHome.findComponent({ name: 'NcSelect' }).props('options')).not.toContainEqual({ value: 'travel', label: 'Drive time' })
	})

	it('applies what the popover changes on top of the current filter', async () => {
		const wrapper = mountBar({ filter: { status: 'visited' } })
		await flushPromises()

		wrapper.findComponent(FiltersPopover).vm.$emit('apply', { category: 'hotel' })

		expect(wrapper.emitted('update:filter')).toEqual([[{ status: 'visited', category: 'hotel' }]])
	})

	it('tells how many places are hidden and clears the drive filter on request', async () => {
		const wrapper = mountBar({ filter: { category: 'hotel', maxDriveSeconds: 7200 }, hiddenNoTravel: 3 })
		await flushPromises()

		expect(wrapper.text()).toContain('3 places without a drive time are hidden')
		await wrapper.findAll('button').find((button) => button.text() === 'Show them')?.trigger('click')

		expect(wrapper.emitted('update:filter')).toEqual([[{ category: 'hotel' }]])
	})

	it('has no hint without a drive filter', async () => {
		const wrapper = mountBar({ filter: {}, hiddenNoTravel: 3 })
		await flushPromises()

		expect(wrapper.text()).not.toContain('are hidden')
	})

	it('emits the search only after the typing paused', async () => {
		vi.useFakeTimers()
		const wrapper = mountBar({ filter: { status: 'visited' } })
		const input = wrapper.find('input[type="text"]')

		await input.setValue('par')
		await input.setValue('paris')
		vi.advanceTimersByTime(SEARCH_DEBOUNCE_MS - 1)
		expect(wrapper.emitted('update:filter')).toBeUndefined()
		vi.advanceTimersByTime(1)

		expect(wrapper.emitted('update:filter')).toEqual([[{ status: 'visited', search: 'paris' }]])
	})
})
