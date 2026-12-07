/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Stop, TripDetails, TripPhotoImport, TripPhotoSource, TripRoute, TripSummary } from '../api/types.ts'

import { defineStore } from 'pinia'
import { ref } from 'vue'
import { conflictingEntity } from '../api/http.ts'
import * as api from '../api/trips.ts'
import { hasUnnamedStops, isUngrouped, withPhoto, withStops } from '../models/tripDetails.ts'

export interface CreatedTrip {
	id: string
	added: number
	skipped: number
}

export const useTripsStore = defineStore('trips', () => {
	const items = ref<TripSummary[]>([])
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
	async function create(name: string, source: TripPhotoSource): Promise<CreatedTrip> {
		const trip = await api.createTrip({ name })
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

	async function remove(id: string): Promise<void> {
		await api.deleteTrip(id)
		items.value = items.value.filter((trip) => trip.id !== id)
		if (current.value?.id === id) {
			current.value = null
		}
	}

	return { items, current, route, dayRoutes, load, open, loadDayRoute, create, rename, remove, renameStop, mergeStops, splitStop, movePhoto, showStop }
})
