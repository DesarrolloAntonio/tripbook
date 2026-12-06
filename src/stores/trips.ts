/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { TripPhotoImport, TripPhotoSource, TripSummary, TripWithPhotos } from '../api/types.ts'

import { defineStore } from 'pinia'
import { ref } from 'vue'
import { createTrip, deleteTrip, getTrip, importPhotos, listTrips, updateTrip } from '../api/trips.ts'

export interface CreatedTrip {
	id: string
	added: number
	skipped: number
}

export const useTripsStore = defineStore('trips', () => {
	const items = ref<TripSummary[]>([])
	/** The trip on screen, with its photos. */
	const current = ref<TripWithPhotos | null>(null)

	async function load(): Promise<void> {
		items.value = await listTrips()
	}

	async function open(id: string): Promise<void> {
		current.value = await getTrip(id)
	}

	/**
	 * Creates the trip and has the server add the photos of `source`; the list is reloaded for its
	 * figures. When the photos cannot be added, the trip is deleted again rather than left empty.
	 */
	async function create(name: string, source: TripPhotoSource): Promise<CreatedTrip> {
		const trip = await createTrip({ name })
		let result: TripPhotoImport
		try {
			result = await importPhotos(trip.id, source)
		} catch (error) {
			await deleteTrip(trip.id).catch(() => undefined)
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
		const trip = await updateTrip(id, { name }, version)
		items.value = items.value.map((item) => item.id === id ? { ...item, ...trip } : item)
		if (current.value?.id === id) {
			current.value = { ...current.value, ...trip }
		}
	}

	async function remove(id: string): Promise<void> {
		await deleteTrip(id)
		items.value = items.value.filter((trip) => trip.id !== id)
		if (current.value?.id === id) {
			current.value = null
		}
	}

	return { items, current, load, open, create, rename, remove }
})
