/*!
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { CreateStopFields, TripPhotoSource } from '../api/types.ts'

import { showError, showInfo, showSuccess, showWarning } from '@nextcloud/dialogs'
import { ref } from 'vue'
import { albumFileIds, createAlbum, syncFilesToAlbum } from '../api/albums.ts'
import { ApiError } from '../api/http.ts'
import { listTripPhotoFiles, markTripPhotosSynced } from '../api/trips.ts'
import { n, t } from '../l10n.ts'
import { importProblem, reportError } from '../reportError.ts'
import { useTripsStore } from '../stores/trips.ts'
import { pickFiles } from '../utils/pickFiles.ts'
import { readTextFile } from '../utils/readTextFile.ts'

const MAX_GPX_BYTES = 2 * 1024 * 1024
const MAX_UPLOAD_BYTES = 25 * 1024 * 1024

export interface PendingGpxImport {
	tripId: string
	xml: string
	total: number
	duplicateCount: number
}

/** Trip-level actions (cover, hiding/restoring photos, importing new photos) with user feedback. */
export function useTripActions() {
	const trips = useTripsStore()
	const importing = ref(false)
	const importingGpx = ref(false)
	const pendingGpxImport = ref<PendingGpxImport | null>(null)
	let gpxRequestToken = 0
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

	/** Pushes newly added local trip photos into the currently linked Photos or Immich album. */
	async function pushLocalPhotosToLinkedAlbum(): Promise<void> {
		const currentTrip = trips.current
		const source = currentTrip?.source
		if (currentTrip === null || currentTrip === undefined || source === null || source === undefined) {
			return
		}
		if (source.kind === 'album') {
			try {
				const files = await listTripPhotoFiles(currentTrip.id)
				const pushed = await syncFilesToAlbum(source.ref, files)
				if (pushed.confirmedFileIds.length > 0) {
					await markTripPhotosSynced(currentTrip.id, source.ref, pushed.confirmedFileIds)
				}
			} catch (error) {
				reportError(t('tripbook', 'Photos were added to the trip, but could not be added to the linked Photos album'), error)
			}
		} else if (source.kind === 'immich') {
			try {
				const result = await trips.syncCurrentImmich()
				if (result.readOnly) {
					showWarning(t('tripbook', 'Your Immich API key is read-only: photos stay in Tripbook, but grant asset.upload, album.create and albumAsset.create in Immich to sync them into the album.'))
				}
			} catch (error) {
				reportError(t('tripbook', 'Photos were added to the trip, but could not be synced to Immich'), error)
			}
		}
	}

	async function syncLinkedAlbum(): Promise<void> {
		const currentTrip = trips.current
		const source = currentTrip?.source
		if (currentTrip === null || currentTrip === undefined || source === null || source === undefined || importing.value) {
			return
		}
		importing.value = true
		try {
			if (source.kind === 'album') {
				const ids = await albumFileIds(source.ref)
				const pulled = ids.length > 0
					? (await trips.importIntoCurrent({ fileIds: ids, album: source.ref, onlyNew: true })).added
					: 0
				const files = await listTripPhotoFiles(currentTrip.id)
				const pushed = await syncFilesToAlbum(source.ref, files)
				if (pushed.confirmedFileIds.length > 0) {
					await markTripPhotosSynced(currentTrip.id, source.ref, pushed.confirmedFileIds)
				}
				if (pulled > 0 || pushed.added > 0) {
					showSuccess(t('tripbook', 'Album synced: {pulled} added to trip, {pushed} added to album', { pulled, pushed: pushed.added }))
				} else {
					showInfo(t('tripbook', 'Album is already up to date'))
				}
				if (pushed.failed > 0) {
					showWarning(n('tripbook', 'Could not add %n photo to the Photos album', 'Could not add %n photos to the Photos album', pushed.failed))
				}
				return
			}
			if (source.kind === 'folder') {
				const result = await trips.syncCurrentFolder()
				if (result.pulled > 0 || result.moved > 0) {
					showSuccess(t('tripbook', 'Folder synced: {pulled} added to trip, {moved} moved to folder', { pulled: result.pulled, moved: result.moved }))
				} else {
					showInfo(t('tripbook', 'Folder is already up to date'))
				}
				return
			}
			const result = await trips.syncCurrentImmich()
			if (result.readOnly) {
				showWarning(t('tripbook', 'Synced {pulled} photo(s) from Immich. Your Immich API key is read-only: grant asset.upload, album.create and albumAsset.create in Immich to push Tripbook photos too.', { pulled: result.pulled }))
			} else if (result.pulled > 0 || result.pushed > 0) {
				showSuccess(t('tripbook', 'Immich album synced: {pulled} added to trip, {pushed} synced to Immich', { pulled: result.pulled, pushed: result.pushed }))
			} else {
				showInfo(t('tripbook', 'Album is already up to date'))
			}
		} catch (error) {
			reportError(t('tripbook', 'Could not sync the linked album'), error)
		} finally {
			importing.value = false
		}
	}

	async function linkPhotosAlbum(albumName: string, createNew: boolean): Promise<boolean> {
		const currentTrip = trips.current
		if (currentTrip === null || currentTrip === undefined || importing.value) {
			return false
		}
		const trimmed = albumName.trim()
		if (trimmed === '') {
			return false
		}
		importing.value = true
		try {
			if (createNew) {
				await createAlbum(trimmed)
			}
			await trips.setSource('album', trimmed)
			let pulled = 0
			if (!createNew) {
				const ids = await albumFileIds(trimmed)
				if (ids.length > 0) {
					pulled = (await trips.importIntoCurrent({ fileIds: ids, album: trimmed, onlyNew: true })).added
				}
			}
			const files = await listTripPhotoFiles(currentTrip.id)
			const pushed = await syncFilesToAlbum(trimmed, files)
			if (pushed.confirmedFileIds.length > 0) {
				await markTripPhotosSynced(currentTrip.id, trimmed, pushed.confirmedFileIds)
			}
			if (createNew) {
				showSuccess(n('tripbook', 'Created Photos album “{name}” with %n photo', 'Created Photos album “{name}” with %n photos', pushed.added, { name: trimmed }))
			} else if (pulled > 0 || pushed.added > 0) {
				showSuccess(t('tripbook', 'Album synced: {pulled} added to trip, {pushed} added to album', { pulled, pushed: pushed.added }))
			} else {
				showSuccess(t('tripbook', 'Linked to Photos album “{name}”', { name: trimmed }))
			}
			if (pushed.failed > 0) {
				showWarning(n('tripbook', 'Could not add %n photo to the Photos album', 'Could not add %n photos to the Photos album', pushed.failed))
			}
			return true
		} catch (error) {
			reportError(t('tripbook', 'Could not link the Photos album'), error)
			return false
		} finally {
			importing.value = false
		}
	}

	async function linkFolder(options: { folderId?: number, createFolderPath?: string }): Promise<boolean> {
		if (importing.value) {
			return false
		}
		importing.value = true
		try {
			const result = await trips.syncCurrentFolder(options)
			showSuccess(t('tripbook', 'Folder synced: {pulled} added to trip, {moved} moved to folder', { pulled: result.pulled, moved: result.moved }))
			return true
		} catch (error) {
			reportError(t('tripbook', 'Could not sync the folder'), error)
			return false
		} finally {
			importing.value = false
		}
	}

	async function linkImmichAlbum(options: { albumId?: string, createAlbumName?: string }): Promise<boolean> {
		if (importing.value) {
			return false
		}
		importing.value = true
		try {
			const result = await trips.syncCurrentImmich(options)
			if (result.readOnly) {
				showWarning(t('tripbook', 'Linked to Immich album “{name}” ({pulled} added to trip). Your Immich API key is read-only: grant asset.upload, album.create and albumAsset.create in Immich to push Tripbook photos too.', { name: result.albumName, pulled: result.pulled }))
			} else {
				showSuccess(t('tripbook', 'Immich album synced: {pulled} added to trip, {pushed} synced to Immich', { pulled: result.pulled, pushed: result.pushed }))
			}
			return true
		} catch (error) {
			if (error instanceof ApiError && error.status === 403) {
				showError(t('tripbook', 'Your Immich API key cannot create albums. Grant album.create, albumAsset.create and asset.upload in Immich settings and update your key.'))
				return false
			}
			reportError(t('tripbook', 'Could not sync the Immich album'), error)
			return false
		} finally {
			importing.value = false
		}
	}

	async function unlinkSource(): Promise<boolean> {
		if (importing.value) {
			return false
		}
		importing.value = true
		try {
			await trips.clearSource()
			showInfo(t('tripbook', 'Album unlinked. All photos remain in the trip and in your library.'))
			return true
		} catch (error) {
			reportError(t('tripbook', 'Could not unlink the album'), error)
			return false
		} finally {
			importing.value = false
		}
	}

	async function addNewPhotos(): Promise<void> {
		await syncLinkedAlbum()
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
		let uploadedCount = 0
		try {
			const result = await trips.uploadPhotosIntoCurrent(valid, stopId)
			uploadedCount = result.uploaded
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
		if (uploadedCount > 0) {
			await pushLocalPhotosToLinkedAlbum()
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
			if (await importPhotos(source)) {
				await pushLocalPhotosToLinkedAlbum()
			}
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

	function isActiveGpxRequest(token: number, tripId: string): boolean {
		return token === gpxRequestToken && trips.current?.id === tripId
	}

	async function saveGpx(tripId: string, xml: string, skipDuplicates: boolean, token: number): Promise<void> {
		const result = await trips.importGpx(xml, skipDuplicates, tripId)
		if (result === null || !isActiveGpxRequest(token, tripId)) {
			return
		}
		if (result.added > 0) {
			showSuccess(n('tripbook', 'Imported %n stop from GPX', 'Imported %n stops from GPX', result.added))
		} else {
			showInfo(t('tripbook', 'No new stops to import'))
		}
	}

	async function importGpxFile(file: File): Promise<void> {
		const tripId = trips.current?.id
		if (tripId === undefined || importingGpx.value) {
			return
		}
		if (file.size > MAX_GPX_BYTES) {
			showError(t('tripbook', 'This GPX file is too large (maximum 2 MB).'))
			return
		}
		const token = ++gpxRequestToken
		importingGpx.value = true
		try {
			const xml = await readTextFile(file)
			if (!isActiveGpxRequest(token, tripId)) {
				return
			}
			const preview = await trips.previewGpx(xml, tripId)
			if (preview === null || !isActiveGpxRequest(token, tripId)) {
				return
			}
			if (preview.duplicateCount > 0) {
				pendingGpxImport.value = { tripId, xml, total: preview.total, duplicateCount: preview.duplicateCount }
				return
			}
			await saveGpx(tripId, xml, false, token)
		} catch (error) {
			if (isActiveGpxRequest(token, tripId)) {
				reportError(importProblem(error, t('tripbook', 'Could not import the GPX file')), error)
			}
		} finally {
			if (token === gpxRequestToken) {
				importingGpx.value = false
			}
		}
	}

	async function confirmGpxImport(skipDuplicates: boolean): Promise<void> {
		const pending = pendingGpxImport.value
		if (pending === null || importingGpx.value) {
			return
		}
		pendingGpxImport.value = null
		if (trips.current?.id !== pending.tripId) {
			return
		}
		const token = ++gpxRequestToken
		importingGpx.value = true
		try {
			await saveGpx(pending.tripId, pending.xml, skipDuplicates, token)
		} catch (error) {
			if (isActiveGpxRequest(token, pending.tripId)) {
				reportError(importProblem(error, t('tripbook', 'Could not import the GPX file')), error)
			}
		} finally {
			if (token === gpxRequestToken) {
				importingGpx.value = false
			}
		}
	}

	function cancelGpxImport(): void {
		gpxRequestToken++
		pendingGpxImport.value = null
		importingGpx.value = false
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
		pendingGpxImport,
		refreshing,
		addingStop,
		savingDates,
		savingBudget,
		savingCover,
		setCover,
		hidePhoto,
		restorePhoto,
		addNewPhotos,
		syncLinkedAlbum,
		linkPhotosAlbum,
		linkFolder,
		linkImmichAlbum,
		unlinkSource,
		importPhotos,
		uploadPhotos,
		addFilesFromPicker,
		refreshPhotoMetadata,
		importGpxFile,
		confirmGpxImport,
		cancelGpxImport,
		saveDates,
		saveBudget,
		saveNotes,
		saveDayNote,
		addStop,
	}
}
