/*!
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { CreatedStop, CreateStopFields, Stop, TripDetails, TripFields, TripFolderSync, TripGpxImport, TripGpxPreview, TripImmichSync, TripPhotoImport, TripPhotoRefresh, TripPhotoSource, TripRoute, TripSummary, UpdateStopFields } from '../api/types.ts'

import { defineStore } from 'pinia'
import { ref } from 'vue'
import { conflictingEntity } from '../api/http.ts'
import * as api from '../api/trips.ts'
import { hasUnnamedStops, isUngrouped, withAddedStop, withoutStop, withPhoto, withStops } from '../models/tripDetails.ts'

export interface CreatedTrip {
	id: string
	added: number
	skipped: number
}

export const useTripsStore = defineStore('trips', () => {
	const items = ref<TripSummary[]>([])
	const loaded = ref(false)
	/** The trip on screen, with its stops and photos. */
	const current = ref<TripDetails | null>(null)
	/** The way between the stops of `current`; null until the server has answered. */
	const route = ref<TripRoute | null>(null)
	/** Routes of individual days of `current`, keyed by day key; cleared whenever its stops change. */
	const dayRoutes = ref<Record<string, TripRoute>>({})
	let routeRequests = 0
	const tripsBeingNamed = new Set<string>()

	async function load(): Promise<void> {
		items.value = await api.listTrips()
		loaded.value = true
	}

	async function open(id: string): Promise<void> {
		const details = await api.getTrip(id)
		show(isUngrouped(details) ? await api.groupStops(id).catch(() => details) : details)
	}

	/** Puts the trip on screen as the server gave it, and asks for what follows from its stops. */
	function show(details: TripDetails): void {
		current.value = details
		void loadRoute(details.id)
		void nameStops(details.id)
	}

	/** Only the answer to the last request counts; without one the stops are joined by straight legs. */
	async function loadRoute(tripId: string): Promise<void> {
		const request = ++routeRequests
		route.value = null
		dayRoutes.value = {}
		const loaded = await api.getTripRoute(tripId).catch(() => null)
		if (request === routeRequests && current.value?.id === tripId) {
			route.value = loaded
		}
	}

	/** Loads and caches the road route of a single day of the open trip. */
	async function loadDayRoute(day: string): Promise<void> {
		const tripId = current.value?.id
		if (tripId === undefined || dayRoutes.value[day] !== undefined) {
			return
		}
		const request = routeRequests
		const loaded = await api.getTripRoute(tripId, day).catch(() => null)
		if (loaded !== null && request === routeRequests && current.value?.id === tripId) {
			dayRoutes.value = { ...dayRoutes.value, [day]: loaded }
		}
	}

	/** The server names the stops in the background too; asking shows the names as they come. */
	async function nameStops(tripId: string): Promise<void> {
		if (tripsBeingNamed.has(tripId) || current.value === null || !hasUnnamedStops(current.value)) {
			return
		}
		tripsBeingNamed.add(tripId)
		await nameStopsInTurns(tripId).catch(() => undefined)
		tripsBeingNamed.delete(tripId)
	}

	async function nameStopsInTurns(tripId: string): Promise<void> {
		let after: string | undefined
		do {
			const turn = await api.nameStops(tripId, after)
			if (current.value?.id !== tripId) {
				return
			}
			current.value = withStops(current.value, turn.stops)
			after = turn.next ?? undefined
		} while (after !== undefined)
	}

	/**
	 * Names a stop of the open trip; null gives it back to the server to name. A name the
	 * server gave it meanwhile does not stand in the way: the rename is then based on that one.
	 */
	async function renameStop(stopId: string, name: string | null): Promise<void> {
		const stop = current.value?.stops.find((candidate) => candidate.id === stopId)
		if (stop === undefined) {
			return
		}
		const renamed = await api.renameStop(stopId, name, stop.version).catch((error: unknown) => {
			const latest = conflictingEntity<Stop>(error, stopId)
			if (latest === undefined) {
				throw error
			}
			return api.renameStop(stopId, name, latest.version)
		})
		showStop(renamed)
		void nameStops(renamed.tripId)
	}

	/** Saves the Markdown note of a stop of the open trip; null clears it. */
	async function setStopNote(stopId: string, note: string | null): Promise<void> {
		const trimmed = note !== null && note.trim() === '' ? null : note
		await updateStop(stopId, { note: trimmed })
	}

	/** Updates fields of a stop (date, coordinates, order, name, note) and refreshes the route when routing inputs changed. */
	async function updateStop(stopId: string, fields: UpdateStopFields): Promise<void> {
		const stop = current.value?.stops.find((candidate) => candidate.id === stopId)
		if (stop === undefined) {
			return
		}
		const updated = await api.updateStop(stopId, fields, stop.version).catch((error: unknown) => {
			const latest = conflictingEntity<Stop>(error, stopId)
			if (latest === undefined) {
				throw error
			}
			return api.updateStop(stopId, fields, latest.version)
		})
		showStop(updated)
		if ('date' in fields || 'latitude' in fields || 'longitude' in fields || 'position' in fields) {
			void loadRoute(updated.tripId)
		}
	}

	/** Persists the order of a day's stops (`position: 0, 1, 2…`) and refreshes the route once. */
	async function reorderStops(stopIds: string[]): Promise<void> {
		const tripId = current.value?.id
		if (tripId === undefined) {
			return
		}
		let changed = false
		for (const [index, stopId] of stopIds.entries()) {
			const stop = current.value?.stops.find((candidate) => candidate.id === stopId)
			if (stop === undefined || stop.position === index) {
				continue
			}
			const updated = await api.updateStop(stopId, { position: index }, stop.version).catch((error: unknown) => {
				const latest = conflictingEntity<Stop>(error, stopId)
				if (latest === undefined) {
					throw error
				}
				return api.updateStop(stopId, { position: index }, latest.version)
			})
			showStop(updated)
			changed = true
		}
		if (changed) {
			void loadRoute(tripId)
		}
	}

	/** Creates a stop by hand in the open trip and refreshes its route. */
	async function addStop(fields: CreateStopFields): Promise<CreatedStop> {
		if (current.value === null) {
			throw new Error('No trip is open')
		}
		const created = await api.createStop(current.value.id, fields)
		if (current.value?.id === created.stop.tripId) {
			current.value = withAddedStop(current.value, created.stop)
			void loadRoute(created.stop.tripId)
		}
		return created
	}

	/** Deletes a stop of the open trip; its photos stay in the trip without a stop. */
	async function removeStop(stopId: string): Promise<void> {
		const tripId = current.value?.id
		if (tripId === undefined) {
			return
		}
		const deleted = await api.deleteStop(stopId)
		if (current.value?.id === tripId) {
			current.value = withoutStop(current.value, stopId, deleted.version)
			void loadRoute(tripId)
		}
	}

	/** Hides or shows again a photo of the open trip; the file stays untouched. */
	async function setPhotoHidden(photoId: string, hidden: boolean): Promise<void> {
		const photo = current.value?.photos.find((candidate) => candidate.id === photoId)
		if (photo === undefined) {
			return
		}
		const updated = await api.setPhotoHidden(photoId, hidden, photo.version)
		if (current.value?.id === updated.tripId) {
			current.value = withPhoto(current.value, updated)
			void loadRoute(updated.tripId)
			void load()
		}
	}

	/** Adds new photos to the open trip from an album or folder and reloads the trip. */
	async function importIntoCurrent(source: TripPhotoSource): Promise<TripPhotoImport> {
		const tripId = current.value?.id
		if (tripId === undefined) {
			throw new Error('No trip is open')
		}
		const result = await api.importPhotos(tripId, source)
		if (result.added + result.restored > 0) {
			await Promise.all([open(tripId), load()])
		}
		return result
	}

	/** Uploads image files directly into the open trip (optionally to a stop) and reloads it. */
	async function uploadPhotosIntoCurrent(files: File[], stopId?: string | null): Promise<{ uploaded: number, failed: number }> {
		const tripId = current.value?.id
		if (tripId === undefined) {
			throw new Error('No trip is open')
		}
		let uploaded = 0
		let failed = 0
		for (const file of files) {
			try {
				await api.uploadTripPhoto(tripId, file, stopId)
				uploaded++
			} catch {
				failed++
			}
		}
		if (uploaded > 0) {
			await Promise.all([open(tripId), load()])
		}
		return { uploaded, failed }
	}

	/** Links or changes the album/folder source of the open trip. */
	async function setSource(kind: 'album' | 'folder' | 'immich', refValue: string): Promise<void> {
		const tripId = current.value?.id
		if (tripId === undefined) {
			throw new Error('No trip is open')
		}
		const updated = await api.setTripSource(tripId, kind, refValue)
		items.value = items.value.map((item) => item.id === updated.id ? { ...item, ...updated } : item)
		if (current.value?.id === updated.id) {
			current.value = { ...current.value, ...updated }
		}
	}

	/** Unlinks the album/folder source of the open trip without deleting any photos. */
	async function clearSource(): Promise<void> {
		const tripId = current.value?.id
		if (tripId === undefined) {
			throw new Error('No trip is open')
		}
		const updated = await api.clearTripSource(tripId)
		items.value = items.value.map((item) => item.id === updated.id ? { ...item, ...updated } : item)
		if (current.value?.id === updated.id) {
			current.value = { ...current.value, ...updated }
		}
	}

	/** Synchronizes the open trip bidirectionally with a Nextcloud Files folder. */
	async function syncCurrentFolder(options: { folderId?: number, createFolderPath?: string } = {}): Promise<TripFolderSync> {
		const tripId = current.value?.id
		if (tripId === undefined) {
			throw new Error('No trip is open')
		}
		const result = await api.syncTripFolder(tripId, options)
		items.value = items.value.map((item) => item.id === result.trip.id ? { ...item, ...result.trip } : item)
		if (result.pulled > 0) {
			await Promise.all([open(tripId), load()])
		} else if (current.value?.id === result.trip.id) {
			current.value = { ...current.value, ...result.trip }
		}
		return result
	}

	/** Synchronizes the open trip bidirectionally with an Immich album (looping batches while hasMore). */
	async function syncCurrentImmich(options: { albumId?: string, createAlbumName?: string } = {}): Promise<TripImmichSync> {
		const tripId = current.value?.id
		if (tripId === undefined) {
			throw new Error('No trip is open')
		}
		const MAX_BATCHES = 200
		let pulled = 0
		let pushed = 0
		let skipped = 0
		let result = await api.syncTripImmich(tripId, options)
		pulled += result.pulled
		pushed += result.pushed
		skipped += result.skipped
		for (let batch = 1; batch < MAX_BATCHES && result.hasMore && !result.readOnly; batch++) {
			result = await api.syncTripImmich(tripId)
			pulled += result.pulled
			pushed += result.pushed
			skipped += result.skipped
		}
		const combined: TripImmichSync = {
			...result,
			pulled,
			pushed,
			skipped,
		}
		items.value = items.value.map((item) => item.id === combined.trip.id ? { ...item, ...combined.trip } : item)
		if (combined.pulled > 0 || combined.pushed > 0) {
			await Promise.all([open(tripId), load()])
		} else if (current.value?.id === combined.trip.id) {
			current.value = { ...current.value, ...combined.trip }
		}
		return combined
	}

	/** Updates fields of the open trip (cover, notes, day notes). */
	async function updateCurrent(fields: Partial<TripFields>): Promise<void> {
		if (current.value === null) {
			return
		}
		const updated = await api.updateTrip(current.value.id, fields, current.value.version)
		items.value = items.value.map((item) => item.id === updated.id ? { ...item, ...updated } : item)
		if (current.value?.id === updated.id) {
			current.value = { ...current.value, ...updated }
		}
	}

	async function setCover(coverPhotoId: string | null): Promise<void> {
		await updateCurrent({ coverPhotoId })
	}

	async function setNotes(notes: string | null): Promise<void> {
		await updateCurrent({ notes: notes !== null && notes.trim() === '' ? null : notes })
	}

	async function setDayNote(date: string, note: string | null): Promise<void> {
		const next = { ...(current.value?.dayNotes ?? {}) }
		if (note === null || note.trim() === '') {
			delete next[date]
		} else {
			next[date] = note
		}
		await updateCurrent({ dayNotes: Object.keys(next).length === 0 ? null : next })
	}

	async function setDates(startDate: string | null, endDate: string | null): Promise<void> {
		await updateCurrent({ startDate, endDate })
	}

	async function setBudget(budgetAmount: number | null, budgetCurrency: string | null): Promise<void> {
		await updateCurrent({ budgetAmount, budgetCurrency })
	}

	/** Creates an empty trip to build by hand from places, optionally with planned dates. */
	async function createEmpty(name: string, dates?: { startDate?: string | null, endDate?: string | null }): Promise<string> {
		const fields: Partial<TripFields> & Pick<TripFields, 'name'> = { name }
		if (dates?.startDate !== undefined) {
			fields.startDate = dates.startDate
		}
		if (dates?.endDate !== undefined) {
			fields.endDate = dates.endDate
		}
		const trip = await api.createTrip(fields)
		await load()
		return trip.id
	}

	/** Shows a stop of the open trip as the server has it now. */
	function showStop(stop: Stop): void {
		if (current.value?.id === stop.tripId) {
			current.value = withStops(current.value, [stop])
		}
	}

	/** Moves the photos of a stop into another one of the open trip. */
	async function mergeStops(stopId: string, intoId: string): Promise<void> {
		show(await api.mergeStops(stopId, intoId))
	}

	/** Starts a new stop at a photo of the stop, with the photos taken from then on. */
	async function splitStop(stopId: string, fromPhotoId: string): Promise<void> {
		show(await api.splitStop(stopId, fromPhotoId))
	}

	/** Puts a photo of the open trip in another of its stops. */
	async function movePhoto(photoId: string, stopId: string): Promise<void> {
		const photo = current.value?.photos.find((candidate) => candidate.id === photoId)
		if (photo === undefined) {
			return
		}
		const moved = await api.movePhoto(photoId, stopId, photo.version)
		if (current.value?.id === moved.tripId) {
			current.value = withPhoto(current.value, moved)
			void loadRoute(moved.tripId)
		}
	}

	/**
	 * Creates the trip and has the server add the photos of `source`; the list is reloaded for its
	 * figures. When the photos cannot be added, the trip is deleted again rather than left empty.
	 */
	async function create(name: string, source: TripPhotoSource, dates?: { startDate?: string | null, endDate?: string | null }): Promise<CreatedTrip> {
		const fields: Partial<TripFields> & Pick<TripFields, 'name'> = { name }
		if (dates?.startDate !== undefined) {
			fields.startDate = dates.startDate
		}
		if (dates?.endDate !== undefined) {
			fields.endDate = dates.endDate
		}
		const trip = await api.createTrip(fields)
		let result: TripPhotoImport
		try {
			result = await api.importPhotos(trip.id, source)
		} catch (error) {
			await api.deleteTrip(trip.id).catch(() => undefined)
			throw error
		}
		await load()
		return { id: trip.id, added: result.added + result.restored, skipped: result.skipped }
	}

	async function rename(id: string, name: string): Promise<void> {
		const version = current.value?.id === id ? current.value.version : items.value.find((trip) => trip.id === id)?.version
		if (version === undefined) {
			return
		}
		const trip = await api.updateTrip(id, { name }, version)
		items.value = items.value.map((item) => item.id === id ? { ...item, ...trip } : item)
		if (current.value?.id === id) {
			current.value = { ...current.value, ...trip }
		}
	}

	/** Re-reads EXIF dates and coordinates from Files for the open trip's photos. */
	async function refreshPhotos(): Promise<TripPhotoRefresh | null> {
		const tripId = current.value?.id
		if (tripId === undefined) {
			return null
		}
		const result = await api.refreshTripPhotos(tripId)
		if (result.updated > 0 && current.value?.id === tripId) {
			show(result.trip)
			await load()
		}
		return result
	}

	/** Previews a GPX file against the stops of the open trip without saving anything. */
	async function previewGpx(xml: string): Promise<TripGpxPreview | null> {
		const tripId = current.value?.id
		if (tripId === undefined) {
			return null
		}
		return api.previewTripGpx(tripId, xml)
	}

	/** Imports waypoints from a GPX file into the open trip. */
	async function importGpx(xml: string, skipDuplicates = false): Promise<TripGpxImport | null> {
		const tripId = current.value?.id
		if (tripId === undefined) {
			return null
		}
		const result = await api.importTripGpx(tripId, xml, skipDuplicates)
		if (current.value?.id === tripId) {
			show(result.trip)
			await load()
		}
		return result
	}

	async function remove(id: string): Promise<void> {
		await api.deleteTrip(id)
		items.value = items.value.filter((trip) => trip.id !== id)
		if (current.value?.id === id) {
			current.value = null
		}
	}

	return {
		items,
		loaded,
		current,
		route,
		dayRoutes,
		load,
		open,
		loadDayRoute,
		create,
		createEmpty,
		rename,
		remove,
		renameStop,
		setStopNote,
		updateStop,
		reorderStops,
		addStop,
		removeStop,
		mergeStops,
		splitStop,
		movePhoto,
		setPhotoHidden,
		importIntoCurrent,
		uploadPhotosIntoCurrent,
		setSource,
		clearSource,
		syncCurrentFolder,
		syncCurrentImmich,
		refreshPhotos,
		previewGpx,
		importGpx,
		setCover,
		setNotes,
		setDayNote,
		setDates,
		setBudget,
		showStop,
	}
})
