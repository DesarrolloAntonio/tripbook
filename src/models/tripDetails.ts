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
	return { ...details, version: stamped(details, [photo]), photos: replaced(details.photos, [photo]) }
}

/** Whether the trip has photos and they were never put into stops (it was made before stops existed). */
export function isUngrouped(details: TripDetails): boolean {
	return details.stops.length === 0 && details.photos.length > 0
}

export function hasUnnamedStops(details: TripDetails): boolean {
	return details.stops.some((stop) => stop.name === null)
}
