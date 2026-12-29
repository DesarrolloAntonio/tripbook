/*!
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { CreateStopFields, TripPhotoSource } from '../api/types.ts'

import { showError, showInfo, showSuccess } from '@nextcloud/dialogs'
import { ref } from 'vue'
import { albumFileIds } from '../api/albums.ts'
import { n, t } from '../l10n.ts'
import { reportError } from '../reportError.ts'
import { useTripsStore } from '../stores/trips.ts'
import { pickFiles } from '../utils/pickFiles.ts'

const MAX_GPX_BYTES = 2 * 1024 * 1024
const MAX_UPLOAD_BYTES = 25 * 1024 * 1024

/** Trip-level actions (cover, hiding/restoring photos, importing new photos) with user feedback. */
export function useTripActions() {
	const trips = useTripsStore()
	const importing = ref(false)
	const importingGpx = ref(false)
	const refreshing = ref(false)
	const addingStop = ref(false)
	const savingDates = ref(false)
	const savingBudget = ref(false)
	const savingCover = ref(false)

	async function setCover(photoId: string | null): Promise<boolean> {
		savingCover.value = true
		try {
			await trips.setCover(photoId)
			showSuccess(t('tripbook', 'Cover updated'))
			return true
		} catch (error) {
			reportError(t('tripbook', 'Could not update the cover'), error)
			return false
		} finally {
			savingCover.value = false
		}
	}

	async function hidePhoto(photoId: string): Promise<boolean> {
		try {
			await trips.setPhotoHidden(photoId, true)
			return true
		} catch (error) {
			reportError(t('tripbook', 'Could not hide the photo'), error)
			return false
		}
	}

	async function restorePhoto(photoId: string): Promise<void> {
		try {
			await trips.setPhotoHidden(photoId, false)
		} catch (error) {
			reportError(t('tripbook', 'Could not show the photo again'), error)
		}
	}

	async function addNewPhotos(): Promise<void> {
		const source = trips.current?.source
		if (source === null || source === undefined || importing.value) {
			return
		}
		importing.value = true
		try {
			let payload: TripPhotoSource
			if (source.kind === 'folder') {
				payload = { folderId: Number(source.ref), onlyNew: true }
			} else if (source.kind === 'immich') {
				payload = { immichAlbumId: source.ref, onlyNew: true }
			} else {
				payload = { fileIds: await albumFileIds(source.ref), album: source.ref, onlyNew: true }
			}
			const result = await trips.importIntoCurrent(payload)
			if (result.added > 0) {
				showSuccess(n('tripbook', 'Added %n photo', 'Added %n photos', result.added))
			} else {
				showInfo(t('tripbook', 'No new photos found'))
			}
		} catch (error) {
			reportError(t('tripbook', 'Could not add new photos'), error)
		} finally {
			importing.value = false
		}
	}

	async function importPhotos(source: TripPhotoSource): Promise<boolean> {
		if (importing.value) {
			return false
		}
		importing.value = true
		try {
			const result = await trips.importIntoCurrent(source)
			const total = result.added + result.restored
			if (total > 0) {
				showSuccess(n('tripbook', 'Added %n photo', 'Added %n photos', total))
			} else {
				showInfo(t('tripbook', 'No new photos found'))
			}
			if (result.skipped > 0) {
				showInfo(n('tripbook', '%n file skipped (not an image or not readable)', '%n files skipped (not images or not readable)', result.skipped))
			}
			return true
		} catch (error) {
			reportError(t('tripbook', 'Could not add photos'), error)
			return false
		} finally {
			importing.value = false
		}
	}

	async function uploadPhotos(files: File[], stopId?: string | null): Promise<void> {
		if (files.length === 0 || importing.value) {
			return
		}
		const valid: File[] = []
		let tooLarge = 0
		for (const file of files) {
			if (file.size > MAX_UPLOAD_BYTES) {
				tooLarge++
			} else {
				valid.push(file)
			}
		}
		if (tooLarge > 0) {
			showError(n('tripbook', '%n photo skipped (larger than 25 MB)', '%n photos skipped (larger than 25 MB)', tooLarge))
		}
		if (valid.length === 0) {
			return
		}
		importing.value = true
		try {
			const result = await trips.uploadPhotosIntoCurrent(valid, stopId)
			if (result.uploaded > 0) {
				showSuccess(n('tripbook', 'Added %n photo', 'Added %n photos', result.uploaded))
			}
			if (result.failed > 0) {
				showError(n('tripbook', 'Could not upload %n photo', 'Could not upload %n photos', result.failed))
			}
		} catch (error) {
			reportError(t('tripbook', 'Could not upload photos'), error)
		} finally {
			importing.value = false
		}
	}

	async function addFilesFromPicker(stopId?: string | null): Promise<void> {
		if (importing.value) {
			return
		}
		try {
			const picked = await pickFiles(t('tripbook', 'Choose photos from Files'))
			if (picked.length === 0) {
				return
			}
			const source: TripPhotoSource = stopId
				? { fileIds: picked.map((file) => file.id), stopId }
				: { fileIds: picked.map((file) => file.id) }
			await importPhotos(source)
		} catch (error) {
			reportError(t('tripbook', 'Could not pick files'), error)
		}
	}

	async function refreshPhotoMetadata(): Promise<void> {
		if (refreshing.value) {
			return
		}
		refreshing.value = true
		try {
			const result = await trips.refreshPhotos()
			if (result === null) {
				return
			}
			if (result.updated > 0) {
				showSuccess(n('tripbook', 'Updated %n photo', 'Updated %n photos', result.updated))
			} else {
				showInfo(t('tripbook', 'All photo dates and locations are up to date'))
			}
		} catch (error) {
			reportError(t('tripbook', 'Could not refresh photo metadata'), error)
		} finally {
			refreshing.value = false
		}
	}

	async function importGpxFile(file: File): Promise<void> {
		if (importingGpx.value) {
			return
		}
		if (file.size > MAX_GPX_BYTES) {
			showError(t('tripbook', 'This GPX file is too large (maximum 2 MB).'))
			return
		}
		importingGpx.value = true
		try {
			const xml = await file.text()
			const result = await trips.importGpx(xml)
			if (result !== null) {
				showSuccess(n('tripbook', 'Imported %n stop from GPX', 'Imported %n stops from GPX', result.added))
			}
		} catch (error) {
			reportError(t('tripbook', 'Could not import the GPX file'), error)
		} finally {
			importingGpx.value = false
		}
	}

	async function saveDates(startDate: string | null, endDate: string | null): Promise<boolean> {
		savingDates.value = true
		try {
			await trips.setDates(startDate, endDate)
			return true
		} catch (error) {
			reportError(t('tripbook', 'Could not save the trip dates'), error)
			return false
		} finally {
			savingDates.value = false
		}
	}

	async function saveBudget(budgetAmount: number | null, budgetCurrency: string | null): Promise<boolean> {
		savingBudget.value = true
		try {
			await trips.setBudget(budgetAmount, budgetCurrency)
			return true
		} catch (error) {
			reportError(t('tripbook', 'Could not save the trip budget'), error)
			return false
		} finally {
			savingBudget.value = false
		}
	}

	async function saveNotes(notes: string | null): Promise<void> {
		try {
			await trips.setNotes(notes)
		} catch (error) {
			reportError(t('tripbook', 'Could not save the notes'), error)
		}
	}

	async function saveDayNote(date: string, note: string | null): Promise<void> {
		try {
			await trips.setDayNote(date, note)
		} catch (error) {
			reportError(t('tripbook', 'Could not save the notes'), error)
		}
	}

	async function addStop(fields: CreateStopFields): Promise<boolean> {
		addingStop.value = true
		try {
			await trips.addStop(fields)
			return true
		} catch (error) {
			reportError(t('tripbook', 'Could not add the stop'), error)
			return false
		} finally {
			addingStop.value = false
		}
	}

	return {
		importing,
		importingGpx,
		refreshing,
		addingStop,
		savingDates,
		savingBudget,
		savingCover,
		setCover,
		hidePhoto,
		restorePhoto,
		addNewPhotos,
		importPhotos,
		uploadPhotos,
		addFilesFromPicker,
		refreshPhotoMetadata,
		importGpxFile,
		saveDates,
		saveBudget,
		saveNotes,
		saveDayNote,
		addStop,
	}
}
