/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Ref } from 'vue'
import type { Photo } from '../api/types.ts'

import { ref, watch } from 'vue'
import { deletePhoto, listPhotos, updatePhoto } from '../api/photos.ts'
import { t } from '../l10n.ts'
import { reportError } from '../reportError.ts'
import { usePlacesStore } from '../stores/places.ts'

/** The photos of a place, in order, with changing a caption and removing a photo. */
export function usePlacePhotos(placeId: Ref<string>) {
	const places = usePlacesStore()
	const photos = ref<Photo[]>([])

	watch(placeId, () => {
		photos.value = []
		return load()
	}, { immediate: true })

	async function load(): Promise<void> {
		const id = placeId.value
		try {
			const fetched = await listPhotos(id)
			// The sidebar may have moved on to another place meanwhile.
			if (id === placeId.value) {
				photos.value = fetched
			}
		} catch (error) {
			reportError(t('tripbook', 'Could not load the photos'), error)
		}
	}

	/** Reloads the photos and the place: every photo write gives the place a new version. */
	async function refresh(): Promise<void> {
		await Promise.all([load(), places.refresh(placeId.value).catch((error: unknown) => reportError(t('tripbook', 'Could not load the place'), error))])
	}

	/**
	 * Runs a photo write, then shows what the server has (also after a failure such as a 412).
	 * Tells whether the write was made.
	 */
	async function write(failureMessage: string, change: () => Promise<unknown>): Promise<boolean> {
		let written = true
		try {
			await change()
		} catch (error) {
			written = false
			reportError(failureMessage, error)
		}
		await refresh()
		return written
	}

	function changeCaption(photo: Photo, caption: string): Promise<boolean> {
		return write(t('tripbook', 'Could not save the caption'), () => updatePhoto(photo.id, { caption: caption || null }, photo.version))
	}

	function remove(photo: Photo): Promise<boolean> {
		return write(t('tripbook', 'Could not delete the photo'), () => deletePhoto(photo.id))
	}

	return { photos, refresh, write, changeCaption, remove }
}
