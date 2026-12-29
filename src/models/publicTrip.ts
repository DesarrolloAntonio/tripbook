/*!
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { PublicTrip, Stop, Trip, TripPhoto } from '../api/types.ts'

/** Projects a sanitized PublicTrip into the shapes shared by the read-only trip models and components. */
export function adaptPublicTrip(publicTrip: PublicTrip): {
	trip: Trip
	stops: Stop[]
	photos: TripPhoto[]
	placeNames: Map<string, string>
} {
	const trip: Trip = {
		id: publicTrip.token,
		version: 1,
		deleted: false,
		createdAt: '',
		updatedAt: '',
		name: publicTrip.name,
		startDate: publicTrip.startDate,
		endDate: publicTrip.endDate,
		notes: publicTrip.notes,
		dayNotes: publicTrip.dayNotes,
		coverPhotoId: publicTrip.coverPhotoId,
		budgetAmount: null,
		budgetCurrency: null,
		source: null,
	}
	const placeNames = new Map<string, string>()
	const stops: Stop[] = publicTrip.stops.map((stop) => {
		if (stop.placeName !== null) {
			placeNames.set(stop.id, stop.placeName)
		}
		return {
			id: stop.id,
			version: 1,
			deleted: false,
			createdAt: '',
			updatedAt: '',
			tripId: publicTrip.token,
			name: stop.name,
			placeId: null,
			match: null,
			note: stop.note,
			date: stop.date,
			latitude: stop.latitude,
			longitude: stop.longitude,
			position: stop.position,
		}
	})
	const photos: TripPhoto[] = publicTrip.photos.map((photo) => ({
		id: photo.id,
		version: 1,
		deleted: false,
		createdAt: '',
		updatedAt: '',
		tripId: publicTrip.token,
		fileId: null,
		externalSource: null,
		externalId: null,
		takenAt: photo.takenAt,
		latitude: photo.latitude,
		longitude: photo.longitude,
		stopId: photo.stopId,
		hidden: false,
	}))
	return { trip, stops, photos, placeNames }
}
