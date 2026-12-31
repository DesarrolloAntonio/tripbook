/*!
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type {
	CategoryKey,
	Deleted,
	Place,
	PlaceFields,
	PlaceImportPayload,
	PlaceImportPreview,
	PlaceImportResult,
	PlaceSort,
	PlaceStatus,
	PlaceSummary,
	PlaceVisit,
	SortOrder,
} from './types.ts'

import { ocs, ocsData, path } from './http.ts'

const HIDDEN_NO_TRAVEL_HEADER = 'x-tripbook-hidden-no-travel'

/** The filters and sort of `GET /places`; unset means "any" (or the server default). */
export interface PlaceFilter {
	search?: string
	/** A built-in category or a category id. */
	category?: CategoryKey
	status?: PlaceStatus
	/** Places must carry every tag in this list (AND, case-insensitive). */
	tags?: string[]
	/** Collection id. */
	collection?: string
	minRating?: number
	maxDriveSeconds?: number
	sort?: PlaceSort
	order?: SortOrder
}

export interface PlacePage {
	items: PlaceSummary[]
	/** Places that `maxDriveSeconds` hid only because their drive time is unknown. */
	hiddenNoTravel: number
}

export type NewPlace = Partial<PlaceFields> & Pick<PlaceFields, 'name'> & { id?: string }

export async function listPlaces(filter: PlaceFilter, limit: number, offset: number): Promise<PlacePage> {
	const response = await ocs<PlaceSummary[]>('GET', '/places', { params: { ...filter, limit, offset } })
	return {
		items: response.data,
		hiddenNoTravel: Number(response.headers[HIDDEN_NO_TRAVEL_HEADER] ?? 0),
	}
}

export function getPlace(id: string): Promise<Place> {
	return ocsData('GET', path`/places/${id}`)
}

export function createPlace(place: NewPlace): Promise<Place> {
	return ocsData('POST', '/places', { body: place })
}

/** Changes only the given fields; `version` is the one the edit is based on (412 if they changed since). */
export function updatePlace(id: string, fields: Partial<PlaceFields>, version: number): Promise<Place> {
	return ocsData('PUT', path`/places/${id}`, { body: fields, ifMatch: version })
}

export function deletePlace(id: string): Promise<Deleted> {
	return ocsData('DELETE', path`/places/${id}`)
}

/** The stops of the user's trips that were at the place, the latest first. */
export function listPlaceVisits(id: string): Promise<PlaceVisit[]> {
	return ocsData('GET', path`/places/${id}/visits`)
}

/** Parses a GeoJSON, Google Maps Takeout (JSON/CSV/ZIP), KML/KMZ, GPX or CSV file and flags probable duplicates. */
export function previewPlaceImport(content: string, fileName?: string, encoding: 'utf8' | 'base64' = 'utf8'): Promise<PlaceImportPreview> {
	return ocsData('POST', '/places/import/preview', { body: { content, fileName: fileName ?? null, encoding } })
}

/** Creates the selected imported places through EntityWriter and optionally links a collection. */
export function importPlaces(payload: PlaceImportPayload): Promise<PlaceImportResult> {
	return ocsData('POST', '/places/import', { body: payload })
}
