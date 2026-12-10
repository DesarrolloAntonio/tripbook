/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Stop, Trip, TripPhoto } from '../api/types.ts'

/** The visible photos of one local date; `date` is null for the photos without one. */
export interface TripDay {
	date: string | null
	photos: TripPhoto[]
}

export interface TripRange {
	start: string | null
	end: string | null
}

function visible(photos: TripPhoto[]): TripPhoto[] {
	return photos.filter((photo) => !photo.hidden)
}

/** The camera's local date of the photo; null when it has none. */
export function dayOf(photo: TripPhoto): string | null {
	return photo.takenAt?.slice(0, 10) ?? null
}

/** The visible photos in the order they were taken; the undated ones last. */
export function inOrderTaken(photos: TripPhoto[]): TripPhoto[] {
	const shown = visible(photos)
	const dated = shown
		.filter((photo) => photo.takenAt !== null)
		.sort((a, b) => a.takenAt!.localeCompare(b.takenAt!) || a.id.localeCompare(b.id))
	const undated = shown
		.filter((photo) => photo.takenAt === null)
		.sort((a, b) => a.id.localeCompare(b.id))
	return [...dated, ...undated]
}

/** Visible photos in the order they were taken, by the camera's local date; undated ones last. */
export function groupByDay(photos: TripPhoto[]): TripDay[] {
	const days: TripDay[] = []
	for (const photo of inOrderTaken(photos)) {
		const date = dayOf(photo)
		const last = days.at(-1)
		if (last?.date === date) {
			last.photos.push(photo)
		} else {
			days.push({ date, photos: [photo] })
		}
	}
	return days
}

/** The dates the user set, each side falling back to the first or last day of the visible photos or stops. */
export function tripRange(trip: Trip, photos: TripPhoto[], stops: readonly Stop[] = []): TripRange {
	const photoDates = groupByDay(photos).map((day) => day.date).filter((date) => date !== null)
	const stopDates = stops.map((stop) => stop.date).filter((date) => date !== null)
	const dates = [...new Set([...photoDates, ...stopDates])].sort((a, b) => a.localeCompare(b))
	return {
		start: trip.startDate ?? dates.at(0) ?? null,
		end: trip.endDate ?? dates.at(-1) ?? null,
	}
}

/** How many visible photos cannot go on the map. */
export function photosWithoutPosition(photos: TripPhoto[]): number {
	return visible(photos).filter((photo) => photo.latitude === null || photo.longitude === null).length
}
