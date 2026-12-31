/*!
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { showError, showInfo, showSuccess, showWarning } from '@nextcloud/dialogs'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { albumFileIds, createAlbum, syncFilesToAlbum } from '../../../src/api/albums.ts'
import { ApiError } from '../../../src/api/http.ts'
import { clearTripSource, getTrip, getTripRoute, importPhotos, importTripGpx, listTripPhotoFiles, listTrips, markTripPhotosSynced, nameStops, previewTripGpx, setTripSource, syncTripFolder, syncTripImmich, uploadTripPhoto } from '../../../src/api/trips.ts'
import { useTripActions } from '../../../src/composables/useTripActions.ts'
import { useTripsStore } from '../../../src/stores/trips.ts'
import { pickFiles } from '../../../src/utils/pickFiles.ts'
import { aTrip, aTripPhoto } from '../fixtures.ts'

vi.mock('@nextcloud/dialogs')
vi.mock('../../../src/api/albums.ts')
vi.mock('../../../src/api/trips.ts')
vi.mock('../../../src/utils/pickFiles.ts')

function setCurrentTrip(source: { kind: 'album' | 'folder' | 'immich', ref: string } | null = null): void {
	const trips = useTripsStore()
	const details = { ...aTrip({ id: 't1', name: 'Alps', source }), stops: [], photos: [] }
	trips.current = details
	vi.mocked(getTrip).mockResolvedValue(details)
}

describe('useTripActions album sync and photo uploads', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		vi.resetAllMocks()
		vi.mocked(listTrips).mockResolvedValue([])
		vi.mocked(getTripRoute).mockResolvedValue({ distanceM: 0, segments: [], legs: [] })
		vi.mocked(nameStops).mockResolvedValue({ stops: [], next: null })
	})

	it('syncs a linked Photos album bidirectionally (pull + push)', async () => {
		setCurrentTrip({ kind: 'album', ref: 'Alps 2026' })
		vi.mocked(albumFileIds).mockResolvedValue([10, 11])
		vi.mocked(importPhotos).mockResolvedValue({ added: 1, restored: 0, skipped: 0, trip: aTrip({ id: 't1' }) })
		vi.mocked(listTripPhotoFiles).mockResolvedValue([{ photoId: 'p1', fileId: 20, path: 'Tripbook/trips/t1/a.jpg', synced: false }])
		vi.mocked(syncFilesToAlbum).mockResolvedValue({ added: 1, failed: 0, confirmedFileIds: [20] })
		vi.mocked(markTripPhotosSynced).mockResolvedValue({ marked: 1 })

		const { syncLinkedAlbum } = useTripActions()
		await syncLinkedAlbum()

		expect(syncFilesToAlbum).toHaveBeenCalledWith('Alps 2026', [{ photoId: 'p1', fileId: 20, path: 'Tripbook/trips/t1/a.jpg', synced: false }])
		expect(markTripPhotosSynced).toHaveBeenCalledWith('t1', 'Alps 2026', [20])
		expect(showSuccess).toHaveBeenCalled()
	})

	it('reports already up to date when Photos album sync finds no changes', async () => {
		setCurrentTrip({ kind: 'album', ref: 'Alps 2026' })
		vi.mocked(albumFileIds).mockResolvedValue([])
		vi.mocked(listTripPhotoFiles).mockResolvedValue([])
		vi.mocked(syncFilesToAlbum).mockResolvedValue({ added: 0, failed: 0, confirmedFileIds: [] })

		const { syncLinkedAlbum } = useTripActions()
		await syncLinkedAlbum()

		expect(markTripPhotosSynced).not.toHaveBeenCalled()
		expect(showInfo).toHaveBeenCalled()
	})

	it('syncs a linked Files folder and links/creates a Photos album', async () => {
		setCurrentTrip({ kind: 'folder', ref: '42' })
		vi.mocked(syncTripFolder).mockResolvedValue({ folderId: 42, folderPath: '/Photos/Alps', pulled: 0, moved: 2, trip: aTrip({ id: 't1', source: { kind: 'folder', ref: '42' } }) })
		const { syncLinkedAlbum, linkPhotosAlbum, linkFolder, unlinkSource } = useTripActions()

		await syncLinkedAlbum()
		expect(showSuccess).toHaveBeenCalled()

		vi.mocked(setTripSource).mockResolvedValue(aTrip({ id: 't1', source: { kind: 'album', ref: 'New Alps' } }))
		vi.mocked(listTripPhotoFiles).mockResolvedValue([{ photoId: 'p1', fileId: 20, path: 'Photos/a.jpg', synced: false }])
		vi.mocked(syncFilesToAlbum).mockResolvedValue({ added: 1, failed: 0, confirmedFileIds: [20] })
		vi.mocked(markTripPhotosSynced).mockResolvedValue({ marked: 1 })
		expect(await linkPhotosAlbum('New Alps', true)).toBe(true)
		expect(createAlbum).toHaveBeenCalledWith('New Alps')
		expect(markTripPhotosSynced).toHaveBeenCalledWith('t1', 'New Alps', [20])

		expect(await linkFolder({ createFolderPath: 'Photos/Alps' })).toBe(true)

		vi.mocked(clearTripSource).mockResolvedValue(aTrip({ id: 't1', source: null }))
		expect(await unlinkSource()).toBe(true)
		expect(showInfo).toHaveBeenCalled()
	})

	it('handles Immich sync success, batching (hasMore), readOnly warning, and 403 create error', async () => {
		setCurrentTrip({ kind: 'immich', ref: 'alb-1' })
		const { syncLinkedAlbum, linkImmichAlbum } = useTripActions()

		vi.mocked(syncTripImmich).mockResolvedValueOnce({ albumId: 'alb-1', albumName: 'Alps', pulled: 2, pushed: 0, skipped: 1, readOnly: true, hasMore: false, trip: aTrip({ id: 't1', source: { kind: 'immich', ref: 'alb-1' } }) })
		await syncLinkedAlbum()
		expect(showWarning).toHaveBeenCalled()

		vi.mocked(syncTripImmich)
			.mockResolvedValueOnce({ albumId: 'alb-1', albumName: 'Alps', pulled: 1, pushed: 20, skipped: 0, readOnly: false, hasMore: true, trip: aTrip({ id: 't1', source: { kind: 'immich', ref: 'alb-1' } }) })
			.mockResolvedValueOnce({ albumId: 'alb-1', albumName: 'Alps', pulled: 0, pushed: 2, skipped: 0, readOnly: false, hasMore: false, trip: aTrip({ id: 't1', source: { kind: 'immich', ref: 'alb-1' } }) })
		expect(await linkImmichAlbum({ albumId: 'alb-1' })).toBe(true)
		expect(syncTripImmich).toHaveBeenCalledTimes(3)
		expect(showSuccess).toHaveBeenCalledWith(expect.stringContaining('22 synced to Immich'))

		vi.mocked(syncTripImmich).mockRejectedValueOnce(new ApiError(403, 'forbidden'))
		expect(await linkImmichAlbum({ createAlbumName: 'Forbidden' })).toBe(false)
		expect(showError).toHaveBeenCalled()
	})

	it('uploads photos to a stop, skips oversized files, and auto-pushes to linked album', async () => {
		setCurrentTrip({ kind: 'album', ref: 'Alps 2026' })
		vi.mocked(uploadTripPhoto).mockResolvedValue(aTripPhoto({ id: 'p-new', fileId: 55 }))
		vi.mocked(listTripPhotoFiles).mockResolvedValue([{ photoId: 'p-new', fileId: 55, path: 'Tripbook/trips/t1/dish.jpg', synced: false }])
		vi.mocked(syncFilesToAlbum).mockResolvedValue({ added: 1, failed: 0, confirmedFileIds: [55] })
		vi.mocked(markTripPhotosSynced).mockResolvedValue({ marked: 1 })

		const okFile = new File(['img'], 'dish.jpg', { type: 'image/jpeg' })
		const hugeFile = { name: 'huge.jpg', size: 26 * 1024 * 1024, type: 'image/jpeg' } as File
		const { uploadPhotos, addFilesFromPicker } = useTripActions()

		await uploadPhotos([okFile, hugeFile], 'stop-1')
		expect(showError).toHaveBeenCalled()
		expect(uploadTripPhoto).toHaveBeenCalledWith('t1', okFile, 'stop-1')
		expect(syncFilesToAlbum).toHaveBeenCalledWith('Alps 2026', [{ photoId: 'p-new', fileId: 55, path: 'Tripbook/trips/t1/dish.jpg', synced: false }])
		expect(markTripPhotosSynced).toHaveBeenCalledWith('t1', 'Alps 2026', [55])

		vi.mocked(pickFiles).mockResolvedValue([{ id: 77, name: 'pic.jpg', path: '/pic.jpg', mime: 'image/jpeg' }])
		vi.mocked(importPhotos).mockResolvedValue({ added: 1, restored: 0, skipped: 0, trip: aTrip({ id: 't1', source: { kind: 'album', ref: 'Alps 2026' } }) })
		await addFilesFromPicker('stop-1')
		expect(importPhotos).toHaveBeenCalledWith('t1', { fileIds: [77], stopId: 'stop-1' })
	})

	it('imports GPX directly when there are no duplicates, and asks before saving when duplicates exist', async () => {
		setCurrentTrip()
		const xml = '<gpx version="1.1"><wpt lat="47.8095" lon="13.0550"><name>Salzburg</name></wpt></gpx>'
		const makeGpxFile = () => {
			const bytes = new TextEncoder().encode(xml)
			const file = new File([bytes], 'alps.gpx', { type: 'application/gpx+xml' })
			Object.defineProperty(file, 'arrayBuffer', { value: () => Promise.resolve(bytes.buffer.slice(bytes.byteOffset, bytes.byteOffset + bytes.byteLength)) })
			return file
		}

		// Clean GPX: imports immediately without setting pendingGpxImport.
		vi.mocked(previewTripGpx).mockResolvedValueOnce({ total: 1, duplicateCount: 0 })
		vi.mocked(importTripGpx).mockResolvedValueOnce({ added: 1, trip: { ...aTrip({ id: 't1' }), stops: [], photos: [] } })

		const { importGpxFile, confirmGpxImport, cancelGpxImport, pendingGpxImport } = useTripActions()
		await importGpxFile(makeGpxFile())

		expect(previewTripGpx).toHaveBeenCalledWith('t1', xml)
		expect(importTripGpx).toHaveBeenCalledWith('t1', xml, false)
		expect(pendingGpxImport.value).toBeNull()
		expect(showSuccess).toHaveBeenCalled()

		// GPX with duplicates: stops before saving and lets the user choose only-new, all, or cancel.
		vi.mocked(previewTripGpx).mockResolvedValueOnce({ total: 3, duplicateCount: 2 })
		await importGpxFile(makeGpxFile())
		expect(importTripGpx).toHaveBeenCalledTimes(1)
		expect(pendingGpxImport.value).toEqual({ tripId: 't1', xml, total: 3, duplicateCount: 2 })

		vi.mocked(importTripGpx).mockResolvedValueOnce({ added: 1, trip: { ...aTrip({ id: 't1' }), stops: [], photos: [] } })
		await confirmGpxImport(true)
		expect(importTripGpx).toHaveBeenLastCalledWith('t1', xml, true)
		expect(pendingGpxImport.value).toBeNull()

		// Add all path.
		vi.mocked(previewTripGpx).mockResolvedValueOnce({ total: 2, duplicateCount: 1 })
		await importGpxFile(makeGpxFile())
		vi.mocked(importTripGpx).mockResolvedValueOnce({ added: 2, trip: { ...aTrip({ id: 't1' }), stops: [], photos: [] } })
		await confirmGpxImport(false)
		expect(importTripGpx).toHaveBeenLastCalledWith('t1', xml, false)

		// Cancel path: does not call importTripGpx.
		vi.mocked(previewTripGpx).mockResolvedValueOnce({ total: 2, duplicateCount: 2 })
		await importGpxFile(makeGpxFile())
		cancelGpxImport()
		expect(pendingGpxImport.value).toBeNull()
		expect(importTripGpx).toHaveBeenCalledTimes(3)
	})

	it('discards an in-flight GPX preview when the user switches trips or leaves and returns', async () => {
		const trips = useTripsStore()
		const tripA = { ...aTrip({ id: 'trip-a', name: 'Trip A' }), stops: [], photos: [] }
		const tripB = { ...aTrip({ id: 'trip-b', name: 'Trip B' }), stops: [], photos: [] }
		const xml = '<gpx version="1.1"><wpt lat="47.8095" lon="13.0550"><name>Salzburg</name></wpt></gpx>'
		const makeGpxFile = () => {
			const bytes = new TextEncoder().encode(xml)
			const file = new File([bytes], 'alps.gpx', { type: 'application/gpx+xml' })
			Object.defineProperty(file, 'arrayBuffer', { value: () => Promise.resolve(bytes.buffer.slice(bytes.byteOffset, bytes.byteOffset + bytes.byteLength)) })
			return file
		}

		function deferred<T>() {
			let resolve!: (value: T) => void
			const promise = new Promise<T>((res) => {
				resolve = res
			})
			return { promise, resolve }
		}

		const { importGpxFile, cancelGpxImport, pendingGpxImport } = useTripActions()

		// Case 1: switch from Trip A to Trip B while preview is in flight (no duplicates).
		trips.current = tripA
		const firstPreview = deferred<{ total: number, duplicateCount: number }>()
		vi.mocked(previewTripGpx).mockReturnValueOnce(firstPreview.promise)
		const firstRun = importGpxFile(makeGpxFile())
		await Promise.resolve()
		trips.current = tripB
		cancelGpxImport()
		firstPreview.resolve({ total: 1, duplicateCount: 0 })
		await firstRun
		expect(importTripGpx).not.toHaveBeenCalled()
		expect(pendingGpxImport.value).toBeNull()

		// Case 2: switch Trip A -> Trip B -> back to Trip A before Trip A's preview resolves.
		trips.current = tripA
		const secondPreview = deferred<{ total: number, duplicateCount: number }>()
		vi.mocked(previewTripGpx).mockReturnValueOnce(secondPreview.promise)
		const secondRun = importGpxFile(makeGpxFile())
		await Promise.resolve()
		trips.current = tripB
		cancelGpxImport()
		trips.current = tripA
		secondPreview.resolve({ total: 1, duplicateCount: 1 })
		await secondRun
		expect(importTripGpx).not.toHaveBeenCalled()
		expect(pendingGpxImport.value).toBeNull()

		// Same A -> B -> A race with duplicateCount: 0 must not save either.
		const thirdPreview = deferred<{ total: number, duplicateCount: number }>()
		vi.mocked(previewTripGpx).mockReturnValueOnce(thirdPreview.promise)
		const thirdRun = importGpxFile(makeGpxFile())
		await Promise.resolve()
		trips.current = tripB
		cancelGpxImport()
		trips.current = tripA
		thirdPreview.resolve({ total: 1, duplicateCount: 0 })
		await thirdRun
		expect(importTripGpx).not.toHaveBeenCalled()
		expect(pendingGpxImport.value).toBeNull()
	})
})
