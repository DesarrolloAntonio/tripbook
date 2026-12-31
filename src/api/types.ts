/*!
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

/** Where the photos of a trip came from: a Photos album by name, a folder by file id, or an Immich album by UUID. */
export interface TripSource {
	kind: 'album' | 'folder' | 'immich'
	ref: string
}

export interface TripFields {
	name: string
	/** ISO dates set by the user; when null the photos give the range. */
	startDate: string | null
	endDate: string | null
	notes: string | null
	/** Markdown notes per day, keyed by `YYYY-MM-DD`. */
	dayNotes: Record<string, string> | null
	coverPhotoId: string | null
	budgetAmount: number | null
	budgetCurrency: string | null
}

export interface Trip extends SyncedRow, TripFields {
	/** Set by the server when photos are added. */
	source: TripSource | null
}

/** A trip as listed, with figures of its visible photos, stops and share state. */
export interface TripSummary extends Trip {
	photoCount: number
	firstTakenAt: string | null
	lastTakenAt: string | null
	firstPhotoId: string | null
	stopCount: number
	shared: boolean
}

/** A place where the traveller stopped: some photos of the trip, which tell where and when it was. */
export interface Stop extends SyncedRow {
	tripId: string
	/** Null until the server or the user names it. */
	name: string | null
	/** The place it was at, or the one the user said it was not: see `match`. Null while nothing is decided. */
	placeId: string | null
	match: StopMatch | null
	/** Markdown note for this stop; null when none. */
	note: string | null
	/** Calendar date `YYYY-MM-DD` for a stop without photos; null when photos decide its day. */
	date: string | null
	/** Optional coordinates for a stop placed without photos. */
	latitude: number | null
	longitude: number | null
	/** Optional manual order within its day (0, 1, 2…); null to order by photo time. */
	position: number | null
}

/** Fields accepted when creating a stop by hand. */
export interface CreateStopFields {
	name?: string | null
	placeId?: string | null
	date?: string | null
	note?: string | null
	latitude?: number | null
	longitude?: number | null
	position?: number | null
}

/** Writable fields when editing a stop via PUT /stops/{id}. */
export interface UpdateStopFields {
	name?: string | null
	date?: string | null
	note?: string | null
	latitude?: number | null
	longitude?: number | null
	position?: number | null
}

/** Answer of creating a stop by hand: the new stop, and its place when one was linked. */
export interface CreatedStop {
	stop: Stop
	place: Place | null
}

/** What the user decided about the place of a stop. */
export type StopMatch = 'confirmed' | 'rejected'

/** The place that a stop the user decided nothing about probably was at. */
export interface PlaceSuggestion {
	stopId: string
	placeId: string
}

/** The places the stops of a trip were at, and the suggested ones, each once. */
export interface TripPlaces {
	places: Place[]
	suggestions: PlaceSuggestion[]
}

/** A stop and the place it was confirmed at. */
export interface StopPlace {
	stop: Stop
	place: Place
}

/** A stop of a trip that was at a place. */
export interface PlaceVisit {
	tripId: string
	tripName: string
	stopId: string
	/** The local date of the stop, `YYYY-MM-DD`; null when none of its photos has one. */
	date: string | null
}

/** A photo in a trip: either a Nextcloud Files reference (`fileId`) or an external Immich asset (`externalSource` + `externalId`). */
export interface TripPhoto extends SyncedRow {
	tripId: string
	fileId: number | null
	externalSource: string | null
	externalId: string | null
	/** Camera local time, `YYYY-MM-DDTHH:MM:SS`, null when unknown. */
	takenAt: string | null
	latitude: number | null
	longitude: number | null
	/** The stop it was taken at; null when it belongs to none. */
	stopId: string | null
	hidden: boolean
}

export interface TripDetails extends Trip {
	stops: Stop[]
	photos: TripPhoto[]
}

/** Result of re-reading EXIF capture dates and coordinates for a trip's photos. */
export interface TripPhotoRefresh {
	updated: number
	unchanged: number
	missing: number
	trip: TripDetails
}

/** Result of checking a GPX file against stops already in a trip before saving. */
export interface TripGpxPreview {
	total: number
	duplicateCount: number
}

/** Result of importing waypoints from a GPX file into a trip. */
export interface TripGpxImport {
	added: number
	trip: TripDetails
}

export interface TripsMapPoint {
	lat: number
	lon: number
	name: string | null
}

/** Ordered located stop coordinates of a trip for the all-trips map overview. */
export interface TripsMapEntry {
	tripId: string
	points: TripsMapPoint[]
}

/** Per-trip statistics item returned by `GET /trips/stats`. */
export interface TripStatItem {
	id: string
	name: string
	startDate: string | null
	endDate: string | null
	year: number | null
	month: number | null
	days: number
	/** Unique ISO calendar dates (`YYYY-MM-DD`) touched by the trip, sorted ascending. */
	dates: string[]
	daysByMonth: Record<string, number>
	distanceM: number | null
	distanceEstimated: boolean
	stops: number
	photos: number
	planned: boolean
	shared: boolean
	coverPhotoId: string | null
	firstPhotoId: string | null
	linkedPlaceIds: string[]
}

/** Travel statistics summary across all live trips of the user. */
export interface TripsStats {
	trips: TripStatItem[]
	visitedPlacesTotal: number
}

/** A stretch of the way between stops: on foot, along the road, or straight where no path is known. */
export interface RouteSegment {
	kind: 'road' | 'foot' | 'straight'
	/** Longitude and latitude of each point, as in GeoJSON. */
	coordinates: [number, number][]
}

/** Routed distance and estimated duration between two consecutive located stops. */
export interface RouteLeg {
	fromStopId: string
	toStopId: string
	kind: 'road' | 'foot' | 'straight'
	distanceM: number
	durationS: number | null
}

export interface TripRoute {
	distanceM: number
	segments: RouteSegment[]
	legs: RouteLeg[]
}

export interface TripShareOptions {
	showMap?: boolean
	showFigures?: boolean
	showDays?: boolean
	showNotes?: boolean
	showPhotos?: boolean
}

export interface TripShare extends Required<TripShareOptions> {
	tripId: string
	token: string
	url: string
	createdAt: string
	updatedAt: string
}

export interface ChecklistItem {
	id: string
	version: number
	deleted: boolean
	createdAt: string
	updatedAt: string
	tripId: string
	category: string
	label: string
	quantity: number
	checked: boolean
	position: number
}

export interface ChecklistItemFields {
	label: string
	category?: string
	quantity?: number
	position?: number
}

export interface ChecklistItemChanges {
	label?: string
	category?: string
	quantity?: number
	checked?: boolean
	position?: number
}

export interface ChecklistTemplateItem {
	category: string
	label: string
	quantity: number
}

export interface ChecklistTemplate {
	id: string
	version: number
	deleted: boolean
	createdAt: string
	updatedAt: string
	name: string
	items: ChecklistTemplateItem[]
}

export interface ChecklistApplyResult {
	added: number
	items: ChecklistItem[]
}

export const BOOKING_KINDS = ['lodging', 'flight', 'train', 'car', 'bus', 'ferry', 'activity', 'other'] as const

export type BookingKind = typeof BOOKING_KINDS[number]

export interface BookingAttachment {
	fileId: number
	name: string
	mime: string | null
	size: number | null
	etag: string | null
	missing: boolean
}

export interface TripBooking {
	id: string
	version: number
	deleted: boolean
	createdAt: string
	updatedAt: string
	tripId: string
	kind: BookingKind
	title: string
	startDate: string | null
	startTime: string | null
	endDate: string | null
	endTime: string | null
	location: string | null
	endLocation: string | null
	provider: string | null
	confirmationCode: string | null
	url: string | null
	notes: string | null
	fileIds: number[]
	attachments: BookingAttachment[]
	position: number
}

export interface TripBookingFields {
	kind?: BookingKind
	title?: string
	startDate?: string | null
	startTime?: string | null
	endDate?: string | null
	endTime?: string | null
	location?: string | null
	endLocation?: string | null
	provider?: string | null
	confirmationCode?: string | null
	url?: string | null
	notes?: string | null
	fileIds?: number[]
	position?: number
}

export const EXPENSE_CATEGORIES = ['lodging', 'transport', 'food', 'activity', 'shopping', 'other'] as const

export type ExpenseCategory = typeof EXPENSE_CATEGORIES[number]

export interface TripExpense {
	id: string
	version: number
	deleted: boolean
	createdAt: string
	updatedAt: string
	tripId: string
	category: ExpenseCategory
	title: string
	amount: number
	currency: string
	date: string | null
	notes: string | null
	bookingId: string | null
	fileIds: number[]
	attachments: BookingAttachment[]
	position: number
}

export interface TripExpenseFields {
	category?: ExpenseCategory
	title?: string
	amount?: number
	currency?: string
	date?: string | null
	notes?: string | null
	bookingId?: string | null
	fileIds?: number[]
	position?: number
}

export interface PublicTripStop {
	id: string
	name: string | null
	placeName: string | null
	note: string | null
	date: string | null
	latitude: number | null
	longitude: number | null
	position: number | null
}

export interface PublicTripPhoto {
	id: string
	takenAt: string | null
	latitude: number | null
	longitude: number | null
	stopId: string | null
}

export interface PublicTripFigures {
	days: number
	stops: number
	photos: number
	distanceM: number | null
}

export interface PublicTrip {
	token: string
	name: string
	startDate: string | null
	endDate: string | null
	notes: string | null
	dayNotes: Record<string, string> | null
	coverPhotoId: string | null
	showMap: boolean
	showFigures: boolean
	showDays: boolean
	showNotes: boolean
	showPhotos: boolean
	figures: PublicTripFigures | null
	stops: PublicTripStop[]
	photos: PublicTripPhoto[]
	route: TripRoute | null
}

export interface PublicTripState {
	trip: PublicTrip | null
	mapStyleUrl: string
}

/** The stops that one call named, and where the next call goes on (null when none is left). */
export interface StopNaming {
	stops: Stop[]
	next: string | null
}

/** Files or Immich assets to add to a trip. */
export type TripPhotoSource = (
	| { fileIds: number[], album?: string, stopId?: string }
	| { folderId: number }
	| { immichAlbumId: string }
	| { immichFrom: string, immichTo: string }
) & { onlyNew?: boolean }

export interface ImmichStatus {
	configured: boolean
	connected: boolean
	publicUrl: string | null
	serverVersion: string | null
}

export interface ImmichAlbum {
	id: string
	name: string
	assetCount: number
	startDate: string | null
	endDate: string | null
	thumbnailAssetId: string | null
}

export interface TripPhotoImport {
	added: number
	restored: number
	skipped: number
	trip: Trip
}

export interface TripPhotoFile {
	photoId: string
	fileId: number
	path: string
	synced: boolean
}

export interface TripPhotosMarkedSynced {
	marked: number
}

export interface TripFolderSync {
	folderId: number
	folderPath: string
	pulled: number
	moved: number
	trip: Trip
}

export interface TripImmichSync {
	albumId: string
	albumName: string
	pulled: number
	pushed: number
	skipped: number
	readOnly: boolean
	hasMore: boolean
	trip: Trip
}

export interface Home {
	lat: number
	lon: number
	label: string | null
}

export interface Settings {
	home: Home | null
	photoFolder: string
	/** How many metres from a stop a place may be to be suggested as its place. */
	matchRadiusM: number
	version: number
}

export interface SettingsChanges {
	home?: Home | null
	photoFolder?: string
	matchRadiusM?: number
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

export type PlaceImportFormat = 'geojson' | 'kml' | 'gpx' | 'csv' | 'kmz' | 'takeout'

export interface PlaceImportCandidate {
	name: string
	description: string | null
	latitude: number | null
	longitude: number | null
	locationText: string | null
	category: string | null
	status: PlaceStatus | null
	rating: number | null
	link: string | null
	tags: string[]
	duplicate: boolean
	duplicateOf: string | null
}

export interface PlaceImportPreview {
	format: PlaceImportFormat
	places: PlaceImportCandidate[]
	total: number
	duplicateCount: number
	skippedInvalid: number
	/** Lists of places inside an archive that could not be read. */
	skippedFiles: string[]
}

export interface PlaceImportPayload {
	places: Array<Omit<PlaceImportCandidate, 'duplicate' | 'duplicateOf'>>
	status?: PlaceStatus
	category?: CategoryKey
	collectionId?: string | null
	tags?: string[]
}

export interface PlaceImportResult {
	created: number
	skipped: number
	collectionFailed: number
	placeIds: string[]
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
	/** The Photos app is enabled for the user: its albums can fill a trip. */
	photosEnabled: boolean
	/** Whether the server makes previews of HEIC photos: Nextcloud leaves that off unless an administrator enables it. */
	heicPreviews: boolean
	/** Whether an administrator configured an Immich server URL. */
	immichConfigured?: boolean
	/** Optional browser-reachable Immich URL for "Open in Immich" links. */
	immichPublicUrl?: string | null
}
