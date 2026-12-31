/*!
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { CreatedStop, CreateStopFields, Deleted, Stop, StopNaming, StopPlace, Trip, TripDetails, TripFields, TripFolderSync, TripGpxImport, TripGpxPreview, TripImmichSync, TripPhoto, TripPhotoFile, TripPhotoImport, TripPhotoRefresh, TripPhotosMarkedSynced, TripPhotoSource, TripPlaces, TripRoute, TripShare, TripShareOptions, TripsMapEntry, TripsStats, TripSummary, UpdateStopFields } from './types.ts'

import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import { apiUrl, ocsData, path } from './http.ts'

/** The most files one import takes (the server refuses more). */
export const MAX_IMPORT_FILES = 2000

/** Every trip of the user, latest created first. */
export function listTrips(): Promise<TripSummary[]> {
	return ocsData('GET', '/trips')
}

/** Ordered located stop coordinates of every live trip of the user. */
export function getTripsMap(): Promise<TripsMapEntry[]> {
	return ocsData('GET', '/trips/map')
}

/** Travel statistics across all live trips of the user. */
export function getTripsStats(): Promise<TripsStats> {
	return ocsData('GET', '/trips/stats')
}

export function getTrip(id: string): Promise<TripDetails> {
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

/** Uploads a raw image file directly into the trip (optionally assigned to `stopId`). */
export function uploadTripPhoto(id: string, file: File, stopId?: string | null): Promise<TripPhoto> {
	return ocsData('PUT', path`/trips/${id}/photos/upload`, {
		params: { name: file.name || 'photo.jpg', stopId: stopId ?? undefined },
		body: file,
		contentType: file.type || 'application/octet-stream',
	})
}

/** Lists visible local Files photos of the trip with their relative paths for WebDAV album sync. */
export function listTripPhotoFiles(id: string): Promise<TripPhotoFile[]> {
	return ocsData('GET', path`/trips/${id}/photos/files`)
}

/** Records local trip photos as confirmed present in the linked Nextcloud Photos album. */
export function markTripPhotosSynced(id: string, album: string, fileIds: number[]): Promise<TripPhotosMarkedSynced> {
	return ocsData('POST', path`/trips/${id}/photos/mark-synced`, { body: { album, fileIds } })
}

/** Links or changes the photo album/folder source of a trip. */
export function setTripSource(id: string, kind: 'album' | 'folder' | 'immich', ref: string): Promise<Trip> {
	return ocsData('PUT', path`/trips/${id}/source`, { body: { kind, ref } })
}

/** Unlinks the photo album/folder source of a trip without touching any photos. */
export function clearTripSource(id: string): Promise<Trip> {
	return ocsData('DELETE', path`/trips/${id}/source`)
}

/** Synchronizes a trip bidirectionally with a Nextcloud Files folder. */
export function syncTripFolder(id: string, options: { folderId?: number, createFolderPath?: string } = {}): Promise<TripFolderSync> {
	return ocsData('POST', path`/trips/${id}/sync-folder`, { body: options })
}

/** Synchronizes a trip bidirectionally with an Immich album. */
export function syncTripImmich(id: string, options: { albumId?: string, createAlbumName?: string } = {}): Promise<TripImmichSync> {
	return ocsData('POST', path`/trips/${id}/sync-immich`, { body: options })
}

/** Re-reads EXIF capture dates and coordinates from Files for the trip's photos. */
export function refreshTripPhotos(id: string): Promise<TripPhotoRefresh> {
	return ocsData('POST', path`/trips/${id}/photos/refresh`)
}

/** Hides a photo from the trip, or shows it again; the file is not touched. */
export function setPhotoHidden(id: string, hidden: boolean, version: number): Promise<TripPhoto> {
	return ocsData('PUT', path`/trip-photos/${id}`, { body: { hidden }, ifMatch: version })
}

/** Puts the photo in another stop of its trip, or in none (null). */
export function movePhoto(id: string, stopId: string | null, version: number): Promise<TripPhoto> {
	return ocsData('PUT', path`/trip-photos/${id}`, { body: { stopId }, ifMatch: version })
}

/** Names the stop; null gives it back to the server to name. */
export function renameStop(id: string, name: string | null, version: number): Promise<Stop> {
	return ocsData('PUT', path`/stops/${id}`, { body: { name }, ifMatch: version })
}

/** Saves the Markdown note of a stop; null clears it. */
export function updateStopNote(id: string, note: string | null, version: number): Promise<Stop> {
	return ocsData('PUT', path`/stops/${id}`, { body: { note }, ifMatch: version })
}

/** Updates one or more writable fields of a stop (date, coordinates, order, name, note). */
export function updateStop(id: string, fields: UpdateStopFields, version: number): Promise<Stop> {
	return ocsData('PUT', path`/stops/${id}`, { body: fields, ifMatch: version })
}

/** Creates a stop of the trip by hand; linking a place marks it visited in the same transaction. */
export function createStop(tripId: string, fields: CreateStopFields): Promise<CreatedStop> {
	return ocsData('POST', path`/trips/${tripId}/stops`, { body: fields })
}

/** Deletes a stop; its photos stay in the trip without a stop. */
export function deleteStop(id: string): Promise<Deleted> {
	return ocsData('DELETE', path`/stops/${id}`)
}

/** Moves the photos of the stop into `intoId` and deletes it; answers the trip as it is then. */
export function mergeStops(id: string, intoId: string): Promise<TripDetails> {
	return ocsData('POST', path`/stops/${id}/merge`, { body: { intoId } })
}

/** Starts a new stop at `fromPhotoId` with the photos taken from then on; answers the trip as it is then. */
export function splitStop(id: string, fromPhotoId: string): Promise<TripDetails> {
	return ocsData('POST', path`/stops/${id}/split`, { body: { fromPhotoId } })
}

/** Has the server put the photos that are in no stop into stops; answers the trip as it is then. */
export function groupStops(tripId: string): Promise<TripDetails> {
	return ocsData('POST', path`/trips/${tripId}/stops/group`)
}

/** Has the server name a few unnamed stops; `after` is the `next` of the call before. */
export function nameStops(tripId: string, after?: string): Promise<StopNaming> {
	return ocsData('POST', path`/trips/${tripId}/stops/name`, { body: { after } })
}

/** The way from stop to stop, by road where the routing service knows one; optional `day` limits it to one day. */
export function getTripRoute(tripId: string, day?: string): Promise<TripRoute> {
	return ocsData('GET', path`/trips/${tripId}/route`, day === undefined ? {} : { params: { day } })
}

/** The places the stops of the trip were at, and the ones suggested for the stops nothing was decided about. */
export function getTripPlaces(tripId: string): Promise<TripPlaces> {
	return ocsData('GET', path`/trips/${tripId}/places`)
}

/** The stop was at the place, which becomes visited. */
export function confirmStopPlace(stopId: string, placeId: string): Promise<StopPlace> {
	return ocsData('POST', path`/stops/${stopId}/place`, { body: { placeId } })
}

/** The stop was not at the place; no place is suggested for it any more. */
export function rejectStopPlace(stopId: string, placeId: string, version: number): Promise<Stop> {
	return ocsData('PUT', path`/stops/${stopId}`, { body: { placeId, match: 'rejected' }, ifMatch: version })
}

/** Forgets what was decided about the place of the stop: a place may be suggested for it again. */
export function forgetStopPlace(stopId: string, version: number): Promise<Stop> {
	return ocsData('PUT', path`/stops/${stopId}`, { body: { placeId: null, match: null }, ifMatch: version })
}

/** URL of a preview of the photo's file that fits in `width` × `height` (an image, not an OCS response). */
export function tripPhotoPreviewUrl(id: string, width: number, height: number): string {
	return apiUrl(path`/trip-photos/${id}/preview`) + `?x=${width}&y=${height}`
}

/** Current public share link of a trip, or null when not shared. */
export function getTripShare(tripId: string): Promise<TripShare | null> {
	return ocsData('GET', path`/trips/${tripId}/share`)
}

/** Creates (or updates) the revocable public share link of a trip. */
export function createTripShare(tripId: string, options: TripShareOptions = {}): Promise<TripShare> {
	return ocsData('POST', path`/trips/${tripId}/share`, { body: options })
}

/** Updates visibility toggles and/or regenerates the public share token. */
export function updateTripShare(tripId: string, changes: TripShareOptions & { regenerate?: boolean }): Promise<TripShare> {
	return ocsData('PUT', path`/trips/${tripId}/share`, { body: changes })
}

/** Revokes the public share link of a trip. */
export function deleteTripShare(tripId: string): Promise<{ revoked: boolean }> {
	return ocsData('DELETE', path`/trips/${tripId}/share`)
}

/** Public preview URL for a visible photo on a shared trip page (no login required). */
export function publicTripPhotoPreviewUrl(token: string, photoId: string, width: number, height: number): string {
	return generateUrl('/apps/tripbook/s/{token}/photos/{photoId}/preview', { token, photoId }) + `?x=${width}&y=${height}`
}

/** Download URL for a trip's GPX 1.1 file (waypoints + road route). */
export function tripGpxUrl(tripId: string): string {
	return apiUrl(path`/trips/${tripId}/gpx`)
}

/** Download URL for a trip's iCalendar (.ics) file (trip dates, bookings and dated stops). */
export function tripIcsUrl(tripId: string): string {
	return apiUrl(path`/trips/${tripId}/ics`)
}

/** Previews waypoints from a GPX XML file to count how many match stops already in the trip. */
export function previewTripGpx(tripId: string, xml: string): Promise<TripGpxPreview> {
	return ocsData('POST', path`/trips/${tripId}/gpx/preview`, { body: { xml } })
}

/** Imports waypoints or route points from a GPX XML file as ordered stops of the trip. */
export function importTripGpx(tripId: string, xml: string, skipDuplicates = false): Promise<TripGpxImport> {
	return ocsData('POST', path`/trips/${tripId}/gpx`, { body: skipDuplicates ? { xml, skipDuplicates: true } : { xml } })
}

/** Public GPX 1.1 download URL for a shared trip (when map is enabled). */
export function publicTripGpxUrl(token: string): string {
	return generateUrl('/apps/tripbook/s/{token}/gpx', { token })
}

/** Public road route of a shared trip, optionally scoped to one day. */
export async function getPublicTripRoute(token: string, day?: string): Promise<TripRoute> {
	const url = generateUrl('/apps/tripbook/s/{token}/route', { token })
	const response = await axios.get<TripRoute>(url, day === undefined ? {} : { params: { day } })
	return response.data
}
