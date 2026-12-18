/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Photo } from '../../../src/api/types.ts'

import { showError } from '@nextcloud/dialogs'
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import PhotosTab from '../../../src/components/PhotosTab.vue'
import { createPhoto, deletePhoto, listPhotos, photoPreviewUrl, updatePhoto, uploadPhotoContent } from '../../../src/api/photos.ts'
import { getPlace } from '../../../src/api/places.ts'
import { clickInBody } from '../bodyPopups.ts'
import { aPhoto, aPlace } from '../fixtures.ts'

vi.mock('@nextcloud/dialogs')
vi.mock('../../../src/api/photos.ts')
vi.mock('../../../src/api/places.ts')
vi.mock('../../../src/stores/stats.ts', () => ({ useStatsStore: () => ({ reload: vi.fn() }) }))

const THREE_PHOTOS = [
	aPhoto({ id: 'a', position: 0, version: 4 }),
	aPhoto({ id: 'b', position: 1, version: 5 }),
	aPhoto({ id: 'c', position: 2, version: 6 }),
]

async function mountTab(photos: Photo[] = THREE_PHOTOS, coverPhotoId: string | null = null) {
	vi.mocked(listPhotos).mockResolvedValue(photos)
	const wrapper = mount(PhotosTab, {
		props: { placeId: 'place-1', coverPhotoId },
		// The delete dialog is rendered in place.
		global: { stubs: { teleport: true } },
	})
	await flushPromises()
	return wrapper
}

/** Clicks an entry of a photo's actions menu (a popover rendered into the body). */
async function chooseAction(wrapper: Awaited<ReturnType<typeof mountTab>>, photoIndex: number, label: string): Promise<void> {
	await wrapper.findAll('button[aria-label="Photo actions"]')[photoIndex]?.trigger('click')
	await clickInBody('menuitem', label)
}

describe('PhotosTab', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		vi.resetAllMocks()
		vi.mocked(getPlace).mockResolvedValue(aPlace())
		vi.mocked(updatePhoto).mockResolvedValue(aPhoto())
		document.body.replaceChildren()
	})

	it('shows the photos as thumbnails and marks the cover', async () => {
		const wrapper = await mountTab(THREE_PHOTOS, 'b')

		expect(wrapper.findAll('img')).toHaveLength(3)
		expect(wrapper.findAll('.photo-tile__cover-badge')).toHaveLength(1)
		expect(wrapper.findAll('li')[1]?.find('.photo-tile__cover-badge').exists()).toBe(true)
	})

	it('writes the new positions with each photo\'s version when one is dragged to another place', async () => {
		const wrapper = await mountTab()
		const [first, , third] = wrapper.findAll('li')

		await third?.trigger('dragstart')
		await first?.trigger('drop')
		await flushPromises()

		expect(updatePhoto).toHaveBeenCalledTimes(3)
		expect(updatePhoto).toHaveBeenNthCalledWith(1, 'c', { position: 0 }, 6)
		expect(updatePhoto).toHaveBeenNthCalledWith(2, 'a', { position: 1 }, 4)
		expect(updatePhoto).toHaveBeenNthCalledWith(3, 'b', { position: 2 }, 5)
	})

	it('moves a photo one step with the keyboard-operable menu, writing only what changed', async () => {
		const wrapper = await mountTab()

		await chooseAction(wrapper, 0, 'Move later')

		expect(updatePhoto).toHaveBeenCalledTimes(2)
		expect(updatePhoto).toHaveBeenNthCalledWith(1, 'b', { position: 0 }, 5)
		expect(updatePhoto).toHaveBeenNthCalledWith(2, 'a', { position: 1 }, 4)
	})

	it('stops at the first failed write of a reorder, shows the saved order and says so', async () => {
		vi.mocked(photoPreviewUrl).mockImplementation((id) => `/preview/${id}`)
		const wrapper = await mountTab()
		vi.mocked(updatePhoto).mockResolvedValueOnce(aPhoto()).mockRejectedValueOnce(new Error('offline'))
		const [first, , third] = wrapper.findAll('li')
		const savedOrder = [THREE_PHOTOS[2], THREE_PHOTOS[0], THREE_PHOTOS[1]].filter((photo): photo is Photo => photo !== undefined)
		vi.mocked(listPhotos).mockResolvedValue(savedOrder)

		await third?.trigger('dragstart')
		await first?.trigger('drop')
		await flushPromises()

		expect(updatePhoto).toHaveBeenCalledTimes(2)
		expect(showError).toHaveBeenCalledWith('Could not reorder the photos. The order shown is the saved one.')
		expect(listPhotos).toHaveBeenCalledTimes(2)
		expect(wrapper.findAll('li').map((item) => item.find('img').attributes('src'))).toEqual(savedOrder.map((photo) => `/preview/${photo.id}`))
	})

	it('reloads the photos and the place after a write, since the place got a new version', async () => {
		const wrapper = await mountTab()
		vi.mocked(getPlace).mockClear()

		await chooseAction(wrapper, 0, 'Move later')

		expect(listPhotos).toHaveBeenCalledTimes(2)
		expect(getPlace).toHaveBeenCalledWith('place-1')
	})

	it('fetches the place only after a write, not when it opens', async () => {
		await mountTab()

		expect(getPlace).not.toHaveBeenCalled()
	})

	it('does nothing when a photo is dropped where it already is', async () => {
		const wrapper = await mountTab()
		const [first] = wrapper.findAll('li')

		await first?.trigger('dragstart')
		await first?.trigger('drop')

		expect(updatePhoto).not.toHaveBeenCalled()
	})

	it('asks to make a photo the cover', async () => {
		const wrapper = await mountTab()

		await chooseAction(wrapper, 1, 'Set as cover')

		expect(wrapper.emitted('setCover')).toEqual([['b']])
	})

	it('saves an edited caption with the photo\'s version', async () => {
		const wrapper = await mountTab()
		const field = wrapper.findAll('input[type="text"]')[1]

		await field?.setValue('At sunset')
		await field?.trigger('blur')
		await flushPromises()

		expect(updatePhoto).toHaveBeenCalledWith('b', { caption: 'At sunset' }, 5)
	})

	it('saves a caption once when Enter is followed by the blur', async () => {
		const wrapper = await mountTab()
		const field = wrapper.findAll('input[type="text"]')[1]

		await field?.setValue('At sunset')
		await field?.trigger('keydown.enter')
		await field?.trigger('blur')
		await flushPromises()

		expect(updatePhoto).toHaveBeenCalledOnce()
	})

	it('keeps a caption that could not be saved as typed and saves it at the next attempt', async () => {
		vi.mocked(updatePhoto).mockRejectedValueOnce(new Error('offline'))
		const wrapper = await mountTab()
		const field = wrapper.findAll('input[type="text"]')[1]
		await field?.setValue('At sunset')
		await field?.trigger('blur')
		await flushPromises()

		await field?.trigger('blur')
		await flushPromises()

		expect((field?.element as HTMLInputElement).value).toBe('At sunset')
		expect(updatePhoto).toHaveBeenCalledTimes(2)
	})

	it('does not save a caption that was not edited', async () => {
		const wrapper = await mountTab()

		await wrapper.find('input[type="text"]').trigger('blur')

		expect(updatePhoto).not.toHaveBeenCalled()
	})

	it('deletes a photo only after the confirmation', async () => {
		vi.mocked(deletePhoto).mockResolvedValue({ id: 'a', version: 5 })
		const wrapper = await mountTab()

		await chooseAction(wrapper, 0, 'Delete')
		expect(deletePhoto).not.toHaveBeenCalled()
		const confirm = wrapper.findAll('button').find((button) => button.text() === 'Delete' && button.attributes('role') !== 'menuitem')
		await confirm?.trigger('click')
		await flushPromises()

		expect(deletePhoto).toHaveBeenCalledWith('a')
	})

	it('credits the author with a safe link to the source, as plain text', async () => {
		const attributed = aPhoto({ attribution: '<b>Jane</b> · CC BY 4.0', sourceUrl: 'https://commons.example/file' })
		const wrapper = await mountTab([attributed])

		const link = wrapper.find('figcaption a')

		expect(link.text()).toBe('<b>Jane</b> · CC BY 4.0')
		expect(link.attributes()).toMatchObject({ href: 'https://commons.example/file', target: '_blank' })
		expect(link.attributes('rel')).toBe('noopener noreferrer')
		expect(wrapper.find('figcaption b').exists()).toBe(false)
	})

	it('uploads the files that were dropped onto it', async () => {
		vi.mocked(createPhoto).mockResolvedValue(aPhoto({ id: 'new' }))
		vi.mocked(uploadPhotoContent).mockResolvedValue(aPhoto({ id: 'new' }))
		const wrapper = await mountTab([])
		const file = new File(['pixels'], 'dropped.png', { type: 'image/png' })

		await wrapper.find('.photos-tab').trigger('drop', { dataTransfer: { files: [file] } })
		await flushPromises()

		expect(createPhoto).toHaveBeenCalledWith('place-1', { position: 0 })
		expect(uploadPhotoContent).toHaveBeenCalledWith('new', file, 'image/png', expect.any(Function))
	})

	it('opens the clicked photo in the lightbox, navigates, and lets it be set as cover', async () => {
		vi.mocked(photoPreviewUrl).mockImplementation((id, x, y) => `/preview/${id}?x=${x}&y=${y}`)
		const captioned = [
			aPhoto({ id: 'a', position: 0, caption: 'First view' }),
			aPhoto({ id: 'b', position: 1, caption: 'Second view', attribution: 'Jane', sourceUrl: 'https://commons.example/b' }),
		]
		const wrapper = await mountTab(captioned, 'a')

		expect(wrapper.find('.photo-lightbox').exists()).toBe(false)

		await wrapper.findAll('.photo-tile__trigger')[1]?.trigger('click')
		await flushPromises()

		const lightbox = wrapper.find('.photo-lightbox')
		expect(lightbox.exists()).toBe(true)
		expect(lightbox.find('.photo-lightbox__image').attributes('src')).toMatch(/^\/preview\/b\?x=\d+&y=\d+$/)
		expect(lightbox.find('.photo-lightbox__caption-text').text()).toBe('Second view')
		expect(lightbox.find('.photo-lightbox__attribution a').attributes('href')).toBe('https://commons.example/b')
		expect(lightbox.find('.photo-lightbox__tool[aria-label="Photo details"]').exists()).toBe(false)

		await lightbox.find('.photo-lightbox__actions button').trigger('click')
		expect(wrapper.emitted('setCover')).toEqual([['b']])

		await lightbox.find('.photo-lightbox__previous').trigger('click')
		await flushPromises()
		expect(lightbox.find('.photo-lightbox__image').attributes('src')).toMatch(/^\/preview\/a\?x=\d+&y=\d+$/)
		expect(lightbox.find('.photo-lightbox__actions button').attributes('disabled')).toBeDefined()

		await lightbox.find('.photo-lightbox__close').trigger('click')
		await flushPromises()
		expect(wrapper.find('.photo-lightbox').exists()).toBe(false)
	})
})
