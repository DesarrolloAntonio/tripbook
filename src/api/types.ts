/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/*
 * The REST payloads, mirroring lib/ResponseDefinitions.php (the `ocs.data` of each response).
 * Dates are ISO 8601 UTC strings.
 */

/** The built-in categories in display order; the same values as PlaceValidator::CATEGORIES. */
export const BUILT_IN_CATEGORIES = ['general', 'place', 'hotel', 'tour', 'route'] as const

export type BuiltInCategory = typeof BUILT_IN_CATEGORIES[number]

/** The category of a place: a built-in one, or the id of one of the user's categories. */
export type CategoryKey = string

export const PLACE_STATUSES = ['planned', 'visited'] as const

export type PlaceStatus = typeof PLACE_STATUSES[number]

/** Sort keys of `GET /places`. */
export const PLACE_SORTS = ['name', 'updated', 'rating', 'travel'] as const

export type PlaceSort = typeof PLACE_SORTS[number]

export const SORT_ORDERS = ['asc', 'desc'] as const

export type SortOrder = typeof SORT_ORDERS[number]

export type TravelStatus = 'ok' | 'pending' | 'failed' | 'no_route' | 'none'

/** The columns every synced row has. */
export interface SyncedRow {
	id: string
	version: number
	deleted: boolean
	createdAt: string
	updatedAt: string
}

/** The fields of a place a client can write. */
export interface PlaceFields {
	name: string
	description: string | null
	latitude: number | null
	longitude: number | null
	locationText: string | null
	category: CategoryKey
	status: PlaceStatus
	rating: number | null
	link: string | null
	sourceUrl: string | null
	tags: string[]
	coverPhotoId: string | null
}

export type Place = SyncedRow & PlaceFields

/** The requesting user's drive time to a place. */
export interface PlaceTravel {
	durationS: number | null
	distanceM: number | null
	status: TravelStatus
}

/** A place as listed by `GET /places`: the row plus the user's drive time. */
export interface PlaceSummary extends Place {
	travel: PlaceTravel | null
}

export interface CollectionFields {
	name: string
	description: string | null
}

export type Collection = SyncedRow & CollectionFields

/** The fields of a category of the user's own; icon and color are keys of img/category-styles.json. */
export interface CategoryFields {
	name: string
	icon: string
	color: string
}

export type Category = SyncedRow & CategoryFields

export interface Membership extends SyncedRow {
	placeId: string
	collectionId: string
}

export interface PhotoFields {
	position: number
	caption: string | null
	attribution: string | null
	sourceUrl: string | null
}

export interface Photo extends SyncedRow, PhotoFields {
	placeId: string
	fileId: number | null
	mime: string | null
}

export interface Home {
	lat: number
	lon: number
	label: string | null
}

export interface Settings {
	home: Home | null
	photoFolder: string
	version: number
}

export interface SettingsChanges {
	home?: Home | null
	photoFolder?: string
}

export interface TagCount {
	tag: string
	count: number
}

export interface Stats {
	all: number
	planned: number
	visited: number
	/** Places per built-in category or category id. */
	categories: Record<CategoryKey, number>
	/** Places per collection id. */
	collections: Record<string, number>
}

export interface Deleted {
	id: string
	version: number
}

export interface GeocodeResult {
	lat: number
	lon: number
	label: string
}

export interface PhotoSuggestion {
	thumbUrl: string
	fullUrl: string
	pageUrl: string
	author: string
	license: string
	licenseUrl: string
}

export type FieldSource = 'osm' | 'wikipedia' | 'wikidata' | 'ai'

export interface AutofillDraft {
	name: string
	latitude: number | null
	longitude: number | null
	locationText: string | null
	/** The autofill only suggests built-in categories. */
	category: BuiltInCategory
	description: string | null
	tags: string[]
	link: string | null
	photoSuggestions: PhotoSuggestion[]
	fieldSources: Partial<Record<keyof PlaceFields, FieldSource>>
}

export interface AutofillSource {
	kind: FieldSource | 'commons'
	url: string | null
}

export interface Autofill {
	status: 'running' | 'done' | 'failed'
	draft: AutofillDraft | null
	sources: AutofillSource[]
}

export interface AutofillStarted {
	id: string
}

/** The body of a 4xx response that is not an entity. */
export interface ErrorBody {
	message: string
	errors: Record<string, string>
}

/** Initial state `config` provided by PageController. */
export interface PageConfig {
	mapStyleUrl: string
	autofillEnabled: boolean
	aiAvailable: boolean
	homeSet: boolean
	/** False with a public geocoder that forbids autocomplete: the place search then waits for Enter. */
	searchAsYouType: boolean
	/** Null until the project has a donation page: no Donate button then. */
	donationUrl: string | null
	repositoryUrl: string
	documentationUrl: string
	/** The installed version of the app. */
	version: string
}
