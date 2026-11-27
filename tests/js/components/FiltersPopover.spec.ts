/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { VueWrapper } from '@vue/test-utils'
import type { PlaceFilter } from '../../../src/api/places.ts'

import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import FiltersPopover from '../../../src/components/FiltersPopover.vue'
import { listTags } from '../../../src/api/tags.ts'

vi.mock('../../../src/api/tags.ts')

interface PopoverProps {
	filter?: PlaceFilter
	homeSet?: boolean
	collectionFixed?: boolean
}

let wrapper: VueWrapper | undefined

async function mountPopover({ filter = {}, homeSet = true, collectionFixed = false }: PopoverProps = {}): Promise<VueWrapper> {
	wrapper = mount(FiltersPopover, { props: { filter, homeSet, collectionFixed }, attachTo: document.body })
	await flushPromises()
	return wrapper
}

function filtersButton(): HTMLButtonElement {
	const button = document.querySelector<HTMLButtonElement>('button[aria-haspopup]')
	if (button === null) {
		throw new Error('The filters button is missing')
	}
	return button
}

async function open(): Promise<void> {
	// A click by the mouse or keyboard focuses the button; the focus returns to it on close.
	filtersButton().focus()
	filtersButton().click()
	await flushPromises()
}

function panelText(): string {
	return document.body.textContent ?? ''
}

describe('FiltersPopover', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		vi.mocked(listTags).mockResolvedValue([])
	})

	afterEach(() => {
		wrapper?.unmount()
		wrapper = undefined
	})

	it('keeps the filters closed until the button is used', async () => {
		await mountPopover()

		expect(filtersButton().textContent).toContain('Filters')
		expect(filtersButton().getAttribute('aria-expanded')).toBe('false')
		expect(panelText()).not.toContain('Category')
	})

	it('offers the filters once opened', async () => {
		await mountPopover()
		await open()

		expect(filtersButton().getAttribute('aria-expanded')).toBe('true')
		for (const label of ['Category', 'Status', 'Rating', 'Tag', 'Collection', 'Max drive time']) {
			expect(panelText()).toContain(label)
		}
	})

	it('hides the drive time filter when no home is set', async () => {
		await mountPopover({ homeSet: false })
		await open()

		expect(panelText()).not.toContain('Max drive time')
	})

	it('does not offer the collection when the route fixes it', async () => {
		await mountPopover({ collectionFixed: true })
		await open()

		expect(panelText()).not.toContain('Collection')
	})

	it('counts the active filters on the button, but not the search', async () => {
		await mountPopover({ filter: { search: 'paris', category: 'hotel', minRating: 4 } })

		expect(filtersButton().getAttribute('aria-label')).toBe('Filters, 2 active')
		expect(filtersButton().textContent).toContain('2')
	})

	it('shows no count without active filters', async () => {
		await mountPopover({ filter: { search: 'paris' } })

		expect(filtersButton().getAttribute('aria-label')).toBe('Filters')
	})

	it('closes on Escape and gives the focus back to the button', async () => {
		await mountPopover()
		await open()

		document.querySelector('.filters-popover')?.dispatchEvent(new KeyboardEvent('keyup', { key: 'Escape', bubbles: true }))
		await flushPromises()

		expect(filtersButton().getAttribute('aria-expanded')).toBe('false')
		expect(document.activeElement).toBe(filtersButton())
	})

	it('applies a changed filter', async () => {
		await mountPopover({ filter: { status: 'visited' } })
		await open()

		const category = document.querySelector<HTMLInputElement>('input[type="search"], input[role="combobox"]')
		expect(category).not.toBeNull()
		category?.dispatchEvent(new MouseEvent('mousedown', { bubbles: true }))
		await flushPromises()
		const hotels = [...document.querySelectorAll<HTMLElement>('[role="option"]')].find((option) => option.textContent?.includes('Hotels'))
		hotels?.click()
		await flushPromises()

		expect(wrapper?.emitted('apply')).toEqual([[{ category: 'hotel' }]])
	})
})
