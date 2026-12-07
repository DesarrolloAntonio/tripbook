/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Stop, SyncedRow, TripDetails, TripPhoto } from '../api/types.ts'

function replaced<T extends SyncedRow>(rows: T[], changed: T[]): T[] {
	return rows.map((row) => changed.find((other) => other.id === row.id) ?? row)
}

/** A write to a stop or a photo gives its version to the trip too, so the next edit of the trip is based on it. */
function stamped(details: TripDetails, written: SyncedRow[]): number {
	return Math.max(details.version, ...written.map((row) => row.version))
}

/** The trip with these stops as the server has them now. */
export function withStops(details: TripDetails, stops: Stop[]): TripDetails {
	return { ...details, version: stamped(details, stops), stops: replaced(details.stops, stops) }
}

/** The trip with this photo as the server has it now. */
export function withPhoto(details: TripDetails, photo: TripPhoto): TripDetails {
	const coverPhotoId = photo.hidden && details.coverPhotoId === photo.id ? null : details.coverPhotoId
	return { ...details, coverPhotoId, version: stamped(details, [photo]), photos: replaced(details.photos, [photo]) }
}

/** The trip with a newly created stop appended. */
export function withAddedStop(details: TripDetails, stop: Stop): TripDetails {
	return { ...details, version: stamped(details, [stop]), stops: [...details.stops, stop] }
}

/** The trip after a stop was deleted: its photos remain without a stop. */
export function withoutStop(details: TripDetails, stopId: string, version: number): TripDetails {
	return {
		...details,
		version: Math.max(details.version, version),
		stops: details.stops.filter((stop) => stop.id !== stopId),
		photos: details.photos.map((photo) => photo.stopId === stopId ? { ...photo, stopId: null, version } : photo),
	}
}

/** Whether the trip has photos and they were never put into stops (it was made before stops existed). */
export function isUngrouped(details: TripDetails): boolean {
	return details.stops.length === 0 && details.photos.length > 0
}

export function hasUnnamedStops(details: TripDetails): boolean {
	return details.stops.some((stop) => stop.name === null)
}
