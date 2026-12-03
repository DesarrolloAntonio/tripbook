/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { CARD_SIZE_STORAGE_KEY } from '../../../src/models/cardSize.ts'
import { bodyElement } from '../bodyPopups.ts'
import { aSummary } from '../fixtures.ts'

enableAutoUnmount(afterEach)

// The size is shared by the whole page: each test loads the modules afresh, with its own storage.
async function load() {
	vi.resetModules()
	const [{ default: CardSizeMenu }, { default: PlacesGrid }, { useCardSize }] = await Promise.all([
		import('../../../src/components/CardSizeMenu.vue'),
		import('../../../src/components/PlacesGrid.vue'),
		import('../../../src/composables/useCardSize.ts'),
	])
	return { CardSizeMenu, PlacesGrid, useCardSize }
}

function gridWidth(grid: { attributes: (name: string) => string | undefined }): string | undefined {
	return grid.attributes('style')
}

describe('card size', () => {
	beforeEach(() => {
		localStorage.clear()
	})

	it('is medium until one is chosen', async () => {
		const { useCardSize } = await load()

		expect(useCardSize().size.value).toBe('medium')
	})

	it('comes back on the next visit', async () => {
		localStorage.setItem(CARD_SIZE_STORAGE_KEY, 'large')
		const { useCardSize } = await load()

		expect(useCardSize().size.value).toBe('large')
	})

	it('ignores a saved value it does not know', async () => {
		localStorage.setItem(CARD_SIZE_STORAGE_KEY, 'huge')
		const { useCardSize } = await load()

		expect(useCardSize().size.value).toBe('medium')
	})

	it('is chosen in the menu, saved, and widens the cards of the grid', async () => {
		const { CardSizeMenu, PlacesGrid } = await load()
		const menu = mount(CardSizeMenu, { global: { stubs: { teleport: true } } })
		const grid = mount(PlacesGrid, {
			props: { places: [aSummary()], homeSet: true, loading: false, hasMore: false },
			global: { stubs: { PlaceCard: true } },
		})
		expect(gridWidth(grid.get('.places-grid'))).toContain('* 60')

		await menu.get('button[aria-label="Card size"]').trigger('click')
		await flushPromises()
		// The menu opens in the body.
		const large = await bodyElement<HTMLInputElement>('input[type="radio"][value="large"]')
		large.click()
		await flushPromises()

		expect(localStorage.getItem(CARD_SIZE_STORAGE_KEY)).toBe('large')
		expect(gridWidth(grid.get('.places-grid'))).toContain('* 90')
	})
})
