/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Ref } from 'vue'
import type { TripDetails } from '../api/types.ts'

import { computed } from 'vue'
import { daysWithStops, photosAsShown, stopsOf, straightRoute, tripFigures } from '../models/tripStops.ts'
import { useTripPlacesStore } from '../stores/tripPlaces.ts'
import { useTripsStore } from '../stores/trips.ts'

/** What the page of a trip shows of its stops, read from its photos and confirmed places. */
export function useTripStops(trip: Ref<TripDetails | null>) {
	const trips = useTripsStore()
	const tripPlaces = useTripPlacesStore()

	const photos = computed(() => trip.value?.photos ?? [])
	const stops = computed(() => stopsOf(trip.value?.stops ?? [], photos.value, tripPlaces.places?.places ?? []))
	const days = computed(() => daysWithStops(stops.value, photos.value, trip.value))
	/** The visible photos in the order the days show them: the lightbox browses them like that. */
	const browsed = computed(() => photosAsShown(days.value))
	/** By road once the server has answered; straight from stop to stop until then. */
	const route = computed(() => trips.route ?? straightRoute(stops.value))
	const figures = computed(() => tripFigures(stops.value, photos.value, trips.route, trip.value))

	return { stops, days, browsed, route, figures }
}
