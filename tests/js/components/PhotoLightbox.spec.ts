/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { flushPromises, mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import PhotoLightbox from '../../../src/components/PhotoLightbox.vue'
import { stopsOf } from '../../../src/models/tripStops.ts'
import { aPhoto, aStop, aTripPhoto } from '../fixtures.ts'

vi.mock('../../../src/components/PhotoLightboxMinimap.vue', () => ({
	default: { template: '<div class="lightbox-minimap-stub" />' },
}))

const photos = [
	aTripPhoto({ id: 'a', fileId: 1, stopId: 's1', takenAt: '2026-08-12T10:00:00', latitude: 37.3861, longitude: -5.9931 }),
	aTripPhoto({ id: 'b', fileId: 2, stopId: 's1', takenAt: '2026-08-12T10:05:00', latitude: 37.3831, longitude: -5.9903 }),
	aTripPhoto({ id: 'c', fileId: 3, stopId: 's2', takenAt: '2026-08-12T10:15:00' }),
]
const stops = stopsOf([
	aStop({ id: 's1', name: 'Cathedral', note: 'Morning visit' }),
	aStop({ id: 's2', name: 'Plaza' }),
], photos)

async function mountAt(index: number) {
	const wrapper = mount(PhotoLightbox, {
		props: { photos, stops, mapStyleUrl: '/style.json', index },
		attachTo: document.body,
	})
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
	it('shows a viewport-sized preview, context topbar, filmstrip, and link to its file', async () => {
		const wrapper = await mountAt(1)

		expect(shownImage()).toBe('b')
		expect(document.querySelector('.photo-lightbox img')?.getAttribute('src')).toContain('x=1024&y=768')
		expect(document.querySelector('a[href$="/f/2"]')).not.toBeNull()
		expect(document.querySelector('.photo-lightbox__counter')?.textContent).toBe('2 / 3')
		expect(document.querySelector('.photo-lightbox__stop-name')?.textContent).toBe('Cathedral')
		expect(document.querySelectorAll('.photo-lightbox__thumb')).toHaveLength(3)

		document.querySelector<HTMLButtonElement>('.photo-lightbox__tool[aria-label="Zoom in"]')!.click()
		await flushPromises()
		expect(document.querySelector('.photo-lightbox img')?.getAttribute('src')).toContain('x=2048&y=2048')
		wrapper.unmount()
	})

	it('toggles zoom on single click on the image and enlarges it to at least 2x its fitted width', async () => {
		const wrapper = await mountAt(0)
		const img = document.querySelector<HTMLImageElement>('.photo-lightbox__image')!
		vi.spyOn(img, 'getBoundingClientRect').mockReturnValue({
			left: 0,
			top: 0,
			right: 600,
			bottom: 400,
			width: 600,
			height: 400,
			x: 0,
			y: 0,
			toJSON: () => ({}),
		})

		img.click()
		await flushPromises()

		expect(img.classList.contains('photo-lightbox__image--zoomed')).toBe(true)
		expect(img.style.width).toBe('1200px')
		expect(img.getAttribute('src')).toContain('x=2048&y=2048')

		img.click()
		await flushPromises()

		expect(img.classList.contains('photo-lightbox__image--zoomed')).toBe(false)
		expect(img.style.width).toBe('')
		wrapper.unmount()
	})

	it('only renders filmstrip thumbnail images within the active window on large trips', async () => {
		const manyPhotos = Array.from({ length: 40 }, (_, i) => aTripPhoto({ id: `p${i}`, fileId: i + 1 }))
		const wrapper = mount(PhotoLightbox, {
			props: { photos: manyPhotos, index: 0 },
			attachTo: document.body,
		})
		await flushPromises()

		expect(document.querySelectorAll('.photo-lightbox__thumb')).toHaveLength(40)
		expect(document.querySelectorAll('.photo-lightbox__thumb img').length).toBeLessThanOrEqual(15)
		wrapper.unmount()
	})

	it('jumps directly to a photo clicked in the bottom filmstrip', async () => {
		const wrapper = await mountAt(0)

		document.querySelectorAll<HTMLButtonElement>('.photo-lightbox__thumb')[2]!.click()
		await flushPromises()

		expect(wrapper.emitted('update:index')).toEqual([[2]])
		wrapper.unmount()
	})

	it('toggles the info drawer with the button or "i" key, shows metadata + minimap, and focuses the map', async () => {
		const wrapper = await mountAt(1)

		expect(document.querySelector('.photo-lightbox__info')).toBeNull()
		press('i')
		await flushPromises()

		const info = document.querySelector('.photo-lightbox__info')
		expect(info).not.toBeNull()
		expect(info?.textContent).toContain('Cathedral')
		expect(info?.textContent).toContain('Morning visit')
		expect(info?.textContent).toContain('37.38310, -5.99030')
		expect(info?.querySelector('.lightbox-minimap-stub')).not.toBeNull()

		document.querySelector<HTMLButtonElement>('.photo-lightbox__map-focus')!.click()
		await flushPromises()

		expect(wrapper.emitted('focusOnMap')).toEqual([[37.3831, -5.9903]])
		expect(wrapper.emitted('update:index')).toEqual([[null]])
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

	it('closes when clicking the top-right close button', async () => {
		const wrapper = await mountAt(1)

		document.querySelector<HTMLButtonElement>('.photo-lightbox__close')!.click()
		await flushPromises()

		expect(wrapper.emitted('update:index')).toEqual([[null]])
		wrapper.unmount()
	})

	it('does not move past the first or the last photo', async () => {
		const wrapper = await mountAt(2)

		press('ArrowRight')
		await flushPromises()

		expect(wrapper.emitted('update:index')).toBeUndefined()
		wrapper.unmount()
	})

	it('hides the file link for Immich photos without a public URL and links to Immich when configured', async () => {
		const immichPhoto = aTripPhoto({ id: 'imm-1', fileId: null, externalSource: 'immich', externalId: 'asset-uuid-9' })
		const withoutPublic = mount(PhotoLightbox, {
			props: { photos: [immichPhoto], index: 0 },
			attachTo: document.body,
		})
		await flushPromises()
		expect(document.querySelector('.photo-lightbox__file')).toBeNull()
		withoutPublic.unmount()

		const withPublic = mount(PhotoLightbox, {
			props: { photos: [immichPhoto], index: 0, immichPublicUrl: 'https://immich.example.org' },
			attachTo: document.body,
		})
		await flushPromises()
		const link = document.querySelector<HTMLAnchorElement>('.photo-lightbox__file')
		expect(link?.href).toBe('https://immich.example.org/photos/asset-uuid-9')
		expect(link?.getAttribute('aria-label')).toBe('Open in Immich')
		withPublic.unmount()
	})

	it('hides photo details when hideInfo is set and shows place caption and attribution', async () => {
		const placePhoto = aPhoto({
			id: 'place-p1',
			fileId: 42,
			caption: 'Sunset from the cliff',
			attribution: 'Jane · CC BY 4.0',
			sourceUrl: 'https://commons.example/cliff',
		})
		const wrapper = mount(PhotoLightbox, {
			props: {
				photos: [placePhoto],
				index: 0,
				previewUrl: (id, x, y) => `/place-photos/${id}?x=${x}&y=${y}`,
				hideInfo: true,
			},
			attachTo: document.body,
		})
		await flushPromises()

		expect(document.querySelector('.photo-lightbox__tool[aria-label="Photo details"]')).toBeNull()
		press('i')
		await flushPromises()
		expect(document.querySelector('.photo-lightbox__info')).toBeNull()

		expect(document.querySelector('.photo-lightbox__image')?.getAttribute('alt')).toBe('Sunset from the cliff')
		expect(document.querySelector('.photo-lightbox__caption-text')?.textContent?.trim()).toBe('Sunset from the cliff')
		const attrLink = document.querySelector<HTMLAnchorElement>('.photo-lightbox__attribution a')
		expect(attrLink?.textContent).toBe('Jane · CC BY 4.0')
		expect(attrLink?.href).toBe('https://commons.example/cliff')
		expect(attrLink?.rel).toBe('noopener noreferrer')
		expect(document.querySelector('a[href$="/f/42"]')).not.toBeNull()
		wrapper.unmount()
	})
})
