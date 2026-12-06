/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Deleted, Trip, TripFields, TripPhoto, TripPhotoImport, TripPhotoSource, TripSummary, TripWithPhotos } from './types.ts'

import { apiUrl, ocsData, path } from './http.ts'

/** The most files one import takes (the server refuses more). */
export const MAX_IMPORT_FILES = 2000

/** Every trip of the user, latest created first. */
export function listTrips(): Promise<TripSummary[]> {
	return ocsData('GET', '/trips')
}

export function getTrip(id: string): Promise<TripWithPhotos> {
	return ocsData('GET', path`/trips/${id}`)
}

export function createTrip(fields: Partial<TripFields> & Pick<TripFields, 'name'>): Promise<Trip> {
	return ocsData('POST', '/trips', { body: fields })
}

/** Changes only the given fields; `version` is the one the edit is based on (412 if they changed since). */
export function updateTrip(id: string, fields: Partial<TripFields>, version: number): Promise<Trip> {
	return ocsData('PUT', path`/trips/${id}`, { body: fields, ifMatch: version })
}

/** Deletes the trip and its photo rows; the files stay where they are. */
export function deleteTrip(id: string): Promise<Deleted> {
	return ocsData('DELETE', path`/trips/${id}`)
}

/** Has the server add the images of `source` to the trip, reading their date and position. */
export function importPhotos(id: string, source: TripPhotoSource): Promise<TripPhotoImport> {
	return ocsData('POST', path`/trips/${id}/photos`, { body: source })
}

/** Hides a photo from the trip, or shows it again; the file is not touched. */
export function setPhotoHidden(id: string, hidden: boolean, version: number): Promise<TripPhoto> {
	return ocsData('PUT', path`/trip-photos/${id}`, { body: { hidden }, ifMatch: version })
}

/** URL of a preview of the photo's file that fits in `width` × `height` (an image, not an OCS response). */
export function tripPhotoPreviewUrl(id: string, width: number, height: number): string {
	return apiUrl(path`/trip-photos/${id}/preview`) + `?x=${width}&y=${height}`
}
