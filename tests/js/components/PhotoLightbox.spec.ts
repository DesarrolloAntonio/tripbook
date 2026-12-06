/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { flushPromises, mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import PhotoLightbox from '../../../src/components/PhotoLightbox.vue'
import { aTripPhoto } from '../fixtures.ts'

const photos = [aTripPhoto({ id: 'a', fileId: 1 }), aTripPhoto({ id: 'b', fileId: 2 }), aTripPhoto({ id: 'c', fileId: 3 })]

async function mountAt(index: number) {
	const wrapper = mount(PhotoLightbox, { props: { photos, index }, attachTo: document.body })
	await flushPromises()
	return wrapper
}

function shownImage(): string | undefined {
	return document.querySelector('.photo-lightbox img')?.getAttribute('src')?.match(/trip-photos\/(\w+)/)?.[1]
}

function press(key: string): void {
	document.dispatchEvent(new KeyboardEvent('keydown', { key, bubbles: true }))
}

describe('PhotoLightbox', () => {
	it('shows a large preview of the photo and links to its file', async () => {
		const wrapper = await mountAt(1)

		expect(shownImage()).toBe('b')
		expect(document.querySelector('.photo-lightbox img')?.getAttribute('src')).toContain('x=2048')
		expect(document.querySelector('a[href$="/f/2"]')).not.toBeNull()
		wrapper.unmount()
	})

	it('lets the page offer actions for the photo on screen', async () => {
		const wrapper = mount(PhotoLightbox, {
			props: { photos, index: 1 },
			slots: { actions: '<template #actions="{ photo }"><button class="action">{{ photo.id }}</button></template>' },
			attachTo: document.body,
		})
		await flushPromises()

		expect(document.querySelector('.photo-lightbox .action')?.textContent).toBe('b')
		wrapper.unmount()
	})

	it('moves with the arrow keys and closes with Escape', async () => {
		const wrapper = await mountAt(1)

		press('ArrowRight')
		press('ArrowLeft')
		press('Escape')
		await flushPromises()

		expect(wrapper.emitted('update:index')).toEqual([[2], [1], [null]])
		wrapper.unmount()
	})

	it('does not move past the first or the last photo', async () => {
		const wrapper = await mountAt(2)

		press('ArrowRight')
		await flushPromises()

		expect(wrapper.emitted('update:index')).toBeUndefined()
		wrapper.unmount()
	})
})
