/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Deleted, Photo, PhotoFields, PhotoSuggestion } from './types.ts'

import { apiUrl, ocsData, path } from './http.ts'

export function listPhotos(placeId: string): Promise<Photo[]> {
	return ocsData('GET', path`/places/${placeId}/photos`)
}

/** Creates the photo row; its image is uploaded afterwards. */
export function createPhoto(placeId: string, fields: Partial<PhotoFields> & { id?: string }): Promise<Photo> {
	return ocsData('POST', path`/places/${placeId}/photos`, { body: fields })
}

/** Changes only the given fields; `version` is the one the edit is based on (412 if they changed since). */
export function updatePhoto(id: string, fields: Partial<PhotoFields>, version: number): Promise<Photo> {
	return ocsData('PUT', path`/photos/${id}`, { body: fields, ifMatch: version })
}

/** Uploads the image of a photo row, sent as `mimeType`; `onProgress` gets the sent share between 0 and 1. */
export function uploadPhotoContent(id: string, file: File, mimeType: string, onProgress: (fraction: number) => void): Promise<Photo> {
	return ocsData('PUT', path`/photos/${id}/content`, { body: file, contentType: mimeType, onUploadProgress: onProgress })
}

export function deletePhoto(id: string): Promise<Deleted> {
	return ocsData('DELETE', path`/photos/${id}`)
}

/** Has the server download a Commons suggestion of the autofill into the place's photos. */
export function importPhoto(placeId: string, suggestion: Pick<PhotoSuggestion, 'fullUrl' | 'pageUrl' | 'author' | 'license'>): Promise<Photo> {
	const { fullUrl, pageUrl, author, license } = suggestion
	return ocsData('POST', path`/places/${placeId}/photos/import`, { body: { fullUrl, pageUrl, author, license } })
}

/** Gives the place a copy of a photo of a trip; the file of the trip photo stays as it is. */
export function addTripPhoto(placeId: string, tripPhotoId: string): Promise<Photo> {
	return ocsData('POST', path`/places/${placeId}/photos/from-trip`, { body: { tripPhotoId } })
}

/** URL of a preview that fits in `width` × `height` (an image, not an OCS response). */
export function photoPreviewUrl(id: string, width: number, height: number): string {
	return apiUrl(path`/photos/${id}/preview`) + `?x=${width}&y=${height}`
}
