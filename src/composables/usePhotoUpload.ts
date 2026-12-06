/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { MaybeRefOrGetter } from 'vue'
import type { Photo } from '../api/types.ts'

import { showError } from '@nextcloud/dialogs'
import { reactive, ref, toValue } from 'vue'
import { createPhoto, deletePhoto, listPhotos, uploadPhotoContent } from '../api/photos.ts'
import { t } from '../l10n.ts'
import { logger } from '../logger.ts'
import { mimeTypeOf, rejectionOf, uploadFailureMessage } from '../models/photoFile.ts'
import { reportError } from '../reportError.ts'

/** A file being uploaded; `progress` is the sent share between 0 and 1. */
export interface Upload {
	name: string
	progress: number
}

/**
 * Uploads image files into a place, one after the other, appended to its photos.
 *
 * Without a `placeId` (a place not saved yet) files wait in `pending` until `flush` is given
 * the id. `flush` clears `pending` (a file that then fails is dropped, with an error toast); if
 * it is never called, `pending` stays. `onUploaded` runs after each batch, so the caller can
 * reload what it shows.
 */
export function usePhotoUpload(placeId?: MaybeRefOrGetter<string | undefined>, onUploaded: () => Promise<void> = () => Promise.resolve()) {
	const pending = ref<File[]>([])
	const uploads = ref<Upload[]>([])
	// Batches run in turn so that their positions follow each other.
	let lastBatch: Promise<void> = Promise.resolve()

	/** Uploads the acceptable `files` into the place, or keeps them until `flush`. */
	function enqueue(files: Iterable<File>): Promise<void> {
		const accepted = [...files].filter(isAcceptable)
		const id = toValue(placeId)
		if (id === undefined) {
			pending.value = [...pending.value, ...accepted]
			return Promise.resolve()
		}
		return uploadBatch(id, accepted)
	}

	/** Uploads the pending files into the (now saved) place `id`. */
	function flush(id: string): Promise<void> {
		const files = pending.value
		pending.value = []
		return uploadBatch(id, files)
	}

	function isAcceptable(file: File): boolean {
		const rejection = rejectionOf(file)
		if (rejection !== undefined) {
			showError(rejection)
		}
		return rejection === undefined
	}

	function uploadBatch(id: string, files: File[]): Promise<void> {
		lastBatch = lastBatch.then(() => uploadInTurn(id, files)).catch((error: unknown) => {
			reportError(t('tripbook', 'Could not upload the photos'), error)
		})
		return lastBatch
	}

	async function uploadInTurn(id: string, files: File[]): Promise<void> {
		if (files.length === 0) {
			return
		}
		// After the last photo, which is not where their number says once some were deleted.
		let position = Math.max(-1, ...(await listPhotos(id)).map((photo) => photo.position)) + 1
		for (const file of files) {
			await uploadOne(id, file, position++)
		}
		await onUploaded()
	}

	async function uploadOne(id: string, file: File, position: number): Promise<void> {
		const upload = reactive<Upload>({ name: file.name, progress: 0 })
		uploads.value.push(upload)
		try {
			await createWithContent(id, file, position, (fraction) => {
				upload.progress = fraction
			})
		} catch (error) {
			reportError(uploadFailureMessage(file, error), error)
		} finally {
			uploads.value = uploads.value.filter((candidate) => candidate !== upload)
		}
	}

	async function createWithContent(id: string, file: File, position: number, onProgress: (fraction: number) => void): Promise<void> {
		const photo = await createPhoto(id, { position })
		try {
			await uploadPhotoContent(photo.id, file, mimeTypeOf(file), onProgress)
		} catch (error) {
			await discard(photo)
			throw error
		}
	}

	/** Removes a photo row that never got its image. */
	async function discard(photo: Photo): Promise<void> {
		try {
			await deletePhoto(photo.id)
		} catch (error) {
			logger.error('Could not remove a photo without an image', { error })
		}
	}

	return { pending, uploads, enqueue, flush }
}
