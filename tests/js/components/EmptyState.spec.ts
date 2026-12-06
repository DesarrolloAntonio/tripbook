/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import EmptyState from '../../../src/components/EmptyState.vue'
import { routes } from '../../../src/router.ts'
import { useUiStore } from '../../../src/stores/ui.ts'

vi.mock('../../../src/api/places.ts')

async function mountAt(path: string) {
	const router = createRouter({ history: createMemoryHistory(), routes })
	await router.push(path)
	useUiStore().followRoute(router.currentRoute.value)
	return mount(EmptyState, { props: { filtered: false }, global: { plugins: [router] } })
}

describe('EmptyState', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
	})

	it('adds the first place of a collection to that collection', async () => {
		const wrapper = await mountAt('/collection/c1')

		expect(wrapper.get('a').attributes('href')).toBe('/collection/c1/place/new')
	})

	it('adds the first place of all over the grid', async () => {
		const wrapper = await mountAt('/')

		expect(wrapper.get('a').attributes('href')).toBe('/place/new')
	})
})
