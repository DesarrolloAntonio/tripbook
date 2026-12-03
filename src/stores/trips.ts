/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { TripPhotoSource, TripSummary, TripWithPhotos } from '../api/types.ts'

import { defineStore } from 'pinia'
import { ref } from 'vue'
import { createTrip, deleteTrip, getTrip, importPhotos, listTrips } from '../api/trips.ts'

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

	/** Creates the trip and has the server add the photos of `source`; the list is reloaded for its figures. */
	async function create(name: string, source: TripPhotoSource): Promise<CreatedTrip> {
		const trip = await createTrip({ name })
		const result = await importPhotos(trip.id, source)
		await load()
		return { id: trip.id, added: result.added + result.restored, skipped: result.skipped }
	}

	async function remove(id: string): Promise<void> {
		await deleteTrip(id)
		items.value = items.value.filter((trip) => trip.id !== id)
		if (current.value?.id === id) {
			current.value = null
		}
	}

	return { items, current, load, open, create, remove }
})
