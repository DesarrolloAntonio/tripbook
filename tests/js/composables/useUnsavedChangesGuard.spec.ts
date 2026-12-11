/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { VueWrapper } from '@vue/test-utils'

import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it } from 'vitest'
import { defineComponent, ref } from 'vue'
import { createMemoryHistory, createRouter } from 'vue-router'
import { useUnsavedChangesGuard } from '../../../src/composables/useUnsavedChangesGuard.ts'

const mounted: VueWrapper[] = []

afterEach(() => {
	while (mounted.length > 0) {
		mounted.pop()?.unmount()
	}
})

async function mountGuard(dirty: { value: boolean }) {
	const router = createRouter({
		history: createMemoryHistory(),
		routes: [
			{ path: '/', component: { template: '<div />' } },
			{ path: '/other', component: { template: '<div />' } },
		],
	})
	await router.push('/')
	await router.isReady()
	let guard!: ReturnType<typeof useUnsavedChangesGuard>
	const Host = defineComponent({
		setup() {
			guard = useUnsavedChangesGuard(() => dirty.value)
			return {}
		},
		template: '<div />',
	})
	const wrapper = mount(Host, { global: { plugins: [router] } })
	mounted.push(wrapper)
	return { wrapper, router, guard }
}

function dispatchBeforeUnload(): BeforeUnloadEvent {
	const event = new Event('beforeunload', { cancelable: true }) as BeforeUnloadEvent
	window.dispatchEvent(event)
	return event
}

describe('useUnsavedChangesGuard', () => {
	it('blocks in-app navigation while dirty until discarded or kept', async () => {
		const dirty = ref(true)
		const { router, guard } = await mountGuard(dirty)

		const nav = router.push('/other')
		await flushPromises()
		expect(guard.asking.value).toBe(true)
		expect(router.currentRoute.value.path).toBe('/')

		guard.keep()
		await nav
		expect(guard.asking.value).toBe(false)
		expect(router.currentRoute.value.path).toBe('/')

		const nav2 = router.push('/other')
		await flushPromises()
		expect(guard.asking.value).toBe(true)

		guard.discard()
		await nav2
		expect(router.currentRoute.value.path).toBe('/other')
	})

	it('warns via beforeunload while dirty and stops after clean, release or unmount', async () => {
		const dirty = ref(false)
		const { guard } = await mountGuard(dirty)

		expect(dispatchBeforeUnload().defaultPrevented).toBe(false)

		dirty.value = true
		expect(dispatchBeforeUnload().defaultPrevented).toBe(true)

		dirty.value = false
		expect(dispatchBeforeUnload().defaultPrevented).toBe(false)

		dirty.value = true
		guard.release()
		expect(dispatchBeforeUnload().defaultPrevented).toBe(false)
	})

	it('removes the beforeunload listener when the component unmounts', async () => {
		const dirty = ref(true)
		const { wrapper } = await mountGuard(dirty)
		expect(dispatchBeforeUnload().defaultPrevented).toBe(true)

		wrapper.unmount()
		expect(dispatchBeforeUnload().defaultPrevented).toBe(false)
	})
})
