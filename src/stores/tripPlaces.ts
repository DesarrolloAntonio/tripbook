/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Stop, TripPlaces } from '../api/types.ts'

import { defineStore } from 'pinia'
import { computed, ref, watch } from 'vue'
import * as api from '../api/trips.ts'
import { usePlacesStore } from './places.ts'
import { useTripsStore } from './trips.ts'

/**
 * The places of the user that the stops of the open trip were at, or probably were at. They are
 * asked for again whenever the trip changes: a stop that moved may be near another place.
 */
export const useTripPlacesStore = defineStore('tripPlaces', () => {
	const trips = useTripsStore()
	/** Null until the server has answered for the open trip as it is now. */
	const places = ref<TripPlaces | null>(null)
	let requests = 0

	/** Every change of the trip, of its stops or of its photos gives the trip a new version. */
	const shown = computed(() => trips.current === null ? null : { id: trips.current.id, version: trips.current.version })

	/** Only the answer to the last request counts; without one the stops show no place. */
	async function load(tripId: string | undefined): Promise<void> {
		const request = ++requests
		const loaded = tripId === undefined ? null : await api.getTripPlaces(tripId).catch(() => null)
		if (request === requests) {
			places.value = loaded
		}
	}

	watch(() => shown.value?.id, () => {
		places.value = null
	})
	watch(() => `${shown.value?.id}:${shown.value?.version}`, () => load(shown.value?.id), { immediate: true })

	/** The stop was at the place, which is visited from now on. */
	async function confirm(stopId: string, placeId: string): Promise<void> {
		const { stop, place } = await api.confirmStopPlace(stopId, placeId)
		usePlacesStore().replace(place)
		trips.showStop(stop)
	}

	/** The stop was not at the place: nothing is suggested for it any more. */
	async function reject(stop: Stop, placeId: string): Promise<void> {
		trips.showStop(await api.rejectStopPlace(stop.id, placeId, stop.version))
	}

	/** Takes back what was decided about the stop: a place may be suggested for it again. */
	async function undecide(stop: Stop): Promise<void> {
		trips.showStop(await api.forgetStopPlace(stop.id, stop.version))
	}

	return { places, confirm, reject, undecide }
})
