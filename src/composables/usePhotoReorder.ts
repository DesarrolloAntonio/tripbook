/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Ref } from 'vue'
import type { Photo } from '../api/types.ts'

import { t } from '@nextcloud/l10n'
import { updatePhoto } from '../api/photos.ts'

/**
 * Moving photos within their place by drag and drop or one step at a time. `write` is the
 * gallery's way of running a photo write (it reloads the photos afterwards).
 */
export function usePhotoReorder(photos: Ref<Photo[]>, write: (failureMessage: string, change: () => Promise<unknown>) => Promise<void>) {
	let dragged: Photo | undefined

	/** Gives the photos the positions 0..n of their new order; only those whose position changed are written. */
	function moveTo(photo: Photo, index: number): Promise<void> {
		const order = photos.value.filter((candidate) => candidate.id !== photo.id)
		order.splice(index, 0, photo)
		const moved = order.flatMap((candidate, position) => candidate.position === position ? [] : [{ candidate, position }])
		if (moved.length === 0) {
			return Promise.resolve()
		}
		return write(t('tripbook', 'Could not reorder the photos. The order shown is the saved one.'), async () => {
			// One after the other: each photo write stamps the place.
			for (const { candidate, position } of moved) {
				await updatePhoto(candidate.id, { position }, candidate.version)
			}
		})
	}

	function moveBy(photo: Photo, offset: number): Promise<void> {
		const target = photos.value.indexOf(photo) + offset
		return target < 0 || target >= photos.value.length ? Promise.resolve() : moveTo(photo, target)
	}

	function startDrag(event: DragEvent, photo: Photo): void {
		// Firefox only starts a drag that carries data.
		event.dataTransfer?.setData('text/plain', photo.id)
		dragged = photo
	}

	function endDrag(): void {
		dragged = undefined
	}

	/** Puts the dragged photo where `target` is. */
	function dropOn(target: Photo): Promise<void> {
		const photo = dragged
		endDrag()
		return photo === undefined || photo === target ? Promise.resolve() : moveTo(photo, photos.value.indexOf(target))
	}

	return { moveBy, startDrag, endDrag, dropOn }
}
