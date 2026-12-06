/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { showError } from '@nextcloud/dialogs'
import { flushPromises } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { ApiError } from '../../../src/api/http.ts'
import { createPhoto, deletePhoto, listPhotos, uploadPhotoContent } from '../../../src/api/photos.ts'
import { usePhotoUpload } from '../../../src/composables/usePhotoUpload.ts'
import { aPhoto } from '../fixtures.ts'

vi.mock('@nextcloud/dialogs')
vi.mock('../../../src/api/photos.ts')

const BYTES_PER_MEGABYTE = 1024 * 1024

function anImage(name = 'tower.png', type = 'image/png'): File {
	return new File(['pixels'], name, { type })
}

describe('usePhotoUpload', () => {
	beforeEach(() => {
		vi.resetAllMocks()
		vi.mocked(listPhotos).mockResolvedValue([])
		vi.mocked(createPhoto).mockResolvedValue(aPhoto({ id: 'new-photo' }))
		vi.mocked(uploadPhotoContent).mockResolvedValue(aPhoto({ id: 'new-photo' }))
	})

	it('rejects a 30 MB file with a message and uploads nothing', async () => {
		const tooBig = new File([new Uint8Array(30 * BYTES_PER_MEGABYTE)], 'huge.jpg', { type: 'image/jpeg' })
		const { enqueue } = usePhotoUpload('place-1')

		await enqueue([tooBig])

		expect(showError).toHaveBeenCalledWith('“huge.jpg” is larger than 25 MB')
		expect(createPhoto).not.toHaveBeenCalled()
	})

	it('rejects a file that is not an accepted image type', async () => {
		const { enqueue } = usePhotoUpload('place-1')

		await enqueue([anImage('notes.pdf', 'application/pdf')])

		expect(showError).toHaveBeenCalledWith('“notes.pdf” is not a JPEG, PNG, WebP or HEIC image')
		expect(createPhoto).not.toHaveBeenCalled()
	})

	it('creates the photo, then uploads its content with the file, in order', async () => {
		const calls: string[] = []
		vi.mocked(createPhoto).mockImplementation(() => {
			calls.push('create')
			return Promise.resolve(aPhoto({ id: 'new-photo' }))
		})
		vi.mocked(uploadPhotoContent).mockImplementation(() => {
			calls.push('content')
			return Promise.resolve(aPhoto({ id: 'new-photo' }))
		})
		const onUploaded = vi.fn(() => Promise.resolve())
		const file = anImage()
		const { enqueue } = usePhotoUpload('place-1', onUploaded)

		await enqueue([file])

		expect(calls).toEqual(['create', 'content'])
		expect(uploadPhotoContent).toHaveBeenCalledWith('new-photo', file, 'image/png', expect.any(Function))
		expect(onUploaded).toHaveBeenCalledOnce()
	})

	it('appends the photos of a batch after the last one, whatever were deleted before it', async () => {
		vi.mocked(listPhotos).mockResolvedValue([aPhoto({ id: 'a', position: 1 }), aPhoto({ id: 'b', position: 4 })])
		const { enqueue } = usePhotoUpload('place-1')

		await enqueue([anImage('one.png'), anImage('two.png')])

		expect(createPhoto).toHaveBeenNthCalledWith(1, 'place-1', { position: 5 })
		expect(createPhoto).toHaveBeenNthCalledWith(2, 'place-1', { position: 6 })
	})

	it('shows the upload while it runs and the sent share', async () => {
		let reportProgress: (fraction: number) => void = () => {}
		vi.mocked(uploadPhotoContent).mockImplementation((_id, _file, _mime, onProgress) => {
			reportProgress = onProgress
			return new Promise(() => {})
		})
		const { enqueue, uploads } = usePhotoUpload('place-1')

		void enqueue([anImage()])
		await flushPromises()
		reportProgress(0.4)

		expect(uploads.value).toEqual([{ name: 'tower.png', progress: 0.4 }])
	})

	it('removes the photo row and tells why when the server refuses the content', async () => {
		vi.mocked(uploadPhotoContent).mockRejectedValue(new ApiError(413))
		const onUploaded = vi.fn(() => Promise.resolve())
		const { enqueue, uploads } = usePhotoUpload('place-1', onUploaded)

		await enqueue([anImage('big.png')])

		expect(deletePhoto).toHaveBeenCalledWith('new-photo')
		expect(showError).toHaveBeenCalledWith('“big.png” is larger than 25 MB')
		expect(uploads.value).toEqual([])
		expect(onUploaded).toHaveBeenCalledOnce()
	})

	it('takes the type of a file the browser left untyped from its extension', async () => {
		const heic = new File(['pixels'], 'IMG_0001.HEIC', { type: '' })
		const { enqueue } = usePhotoUpload('place-1')

		await enqueue([heic])

		expect(uploadPhotoContent).toHaveBeenCalledWith('new-photo', heic, 'image/heic', expect.any(Function))
	})

	it('keeps later batches running after a batch failed', async () => {
		vi.mocked(listPhotos).mockRejectedValueOnce(new ApiError(500))
		const { enqueue } = usePhotoUpload('place-1')

		await enqueue([anImage('one.png')])
		await enqueue([anImage('two.png')])

		expect(showError).toHaveBeenCalledWith('Could not upload the photos')
		expect(createPhoto).toHaveBeenCalledOnce()
	})

	it('waits for the caller to reload after a batch', async () => {
		let reloaded = false
		const { enqueue } = usePhotoUpload('place-1', async () => {
			await Promise.resolve()
			reloaded = true
		})

		await enqueue([anImage()])

		expect(reloaded).toBe(true)
	})

	it('keeps files without a place pending until flushed with its id', async () => {
		const { enqueue, flush, pending } = usePhotoUpload()
		const file = anImage()

		await enqueue([file])

		expect(pending.value).toEqual([file])
		expect(createPhoto).not.toHaveBeenCalled()

		await flush('place-9')

		expect(createPhoto).toHaveBeenCalledWith('place-9', { position: 0 })
		expect(uploadPhotoContent).toHaveBeenCalledWith('new-photo', file, 'image/png', expect.any(Function))
		expect(pending.value).toEqual([])
	})
})
