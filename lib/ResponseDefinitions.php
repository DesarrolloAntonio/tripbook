<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook;

/**
 * API shapes for psalm and the OpenAPI extractor (aliases must start with "Tripbook").
 *
 * Rows are Sync\Serializer output: every column by its camelCase name, dates as ISO 8601
 * UTC ("2026-11-25T10:00:00+00:00").
 *
 * @psalm-type TripbookSyncPlace = array{
 *     id: string,
 *     version: int,
 *     deleted: bool,
 *     createdAt: string,
 *     updatedAt: string,
 *     name: string,
 *     description: ?string,
 *     latitude: ?float,
 *     longitude: ?float,
 *     locationText: ?string,
 *     category: string,
 *     status: string,
 *     rating: ?int,
 *     link: ?string,
 *     sourceUrl: ?string,
 *     tags: list<string>,
 *     coverPhotoId: ?string,
 * }
 *
 * @psalm-type TripbookPlaceTravel = array{
 *     durationS: ?int,
 *     distanceM: ?int,
 *     status: string,
 * }
 *
 * @psalm-type TripbookPlaceListItem = array{
 *     id: string,
 *     version: int,
 *     deleted: bool,
 *     createdAt: string,
 *     updatedAt: string,
 *     name: string,
 *     description: ?string,
 *     latitude: ?float,
 *     longitude: ?float,
 *     locationText: ?string,
 *     category: string,
 *     status: string,
 *     rating: ?int,
 *     link: ?string,
 *     sourceUrl: ?string,
 *     tags: list<string>,
 *     coverPhotoId: ?string,
 *     travel: ?TripbookPlaceTravel,
 * }
 *
 * @psalm-type TripbookTagCount = array{
 *     tag: string,
 *     count: int,
 * }
 *
 * @psalm-type TripbookTagRewrite = array{
 *     places: int,
 * }
 *
 * @psalm-type TripbookStats = array{
 *     all: int,
 *     planned: int,
 *     visited: int,
 *     categories: array<string, int>,
 *     collections: array<string, int>,
 * }
 *
 * @psalm-type TripbookSyncCollection = array{
 *     id: string,
 *     version: int,
 *     deleted: bool,
 *     createdAt: string,
 *     updatedAt: string,
 *     name: string,
 *     description: ?string,
 * }
 *
 * @psalm-type TripbookSyncCategory = array{
 *     id: string,
 *     version: int,
 *     deleted: bool,
 *     createdAt: string,
 *     updatedAt: string,
 *     name: string,
 *     icon: string,
 *     color: string,
 * }
 *
 * @psalm-type TripbookSyncMembership = array{
 *     id: string,
 *     version: int,
 *     deleted: bool,
 *     createdAt: string,
 *     updatedAt: string,
 *     placeId: string,
 *     collectionId: string,
 * }
 *
 * @psalm-type TripbookSyncPhoto = array{
 *     id: string,
 *     version: int,
 *     deleted: bool,
 *     createdAt: string,
 *     updatedAt: string,
 *     placeId: string,
 *     position: int,
 *     caption: ?string,
 *     attribution: ?string,
 *     sourceUrl: ?string,
 *     fileId: ?int,
 *     mime: ?string,
 * }
 *
 * @psalm-type TripbookSyncTrip = array{
 *     id: string,
 *     version: int,
 *     deleted: bool,
 *     createdAt: string,
 *     updatedAt: string,
 *     name: string,
 *     startDate: ?string,
 *     endDate: ?string,
 *     notes: ?string,
 *     dayNotes: ?array<string, string>,
 *     coverPhotoId: ?string,
 *     source: ?array{kind: string, ref: string},
 *     budgetAmount: ?float,
 *     budgetCurrency: ?string,
 * }
 *
 * @psalm-type TripbookSyncTripPhoto = array{
 *     id: string,
 *     version: int,
 *     deleted: bool,
 *     createdAt: string,
 *     updatedAt: string,
 *     tripId: string,
 *     fileId: ?int,
 *     externalSource: ?string,
 *     externalId: ?string,
 *     takenAt: ?string,
 *     latitude: ?float,
 *     longitude: ?float,
 *     stopId: ?string,
 *     hidden: bool,
 * }
 *
 * @psalm-type TripbookSyncStop = array{
 *     id: string,
 *     version: int,
 *     deleted: bool,
 *     createdAt: string,
 *     updatedAt: string,
 *     tripId: string,
 *     name: ?string,
 *     placeId: ?string,
 *     match: ?string,
 *     note: ?string,
 *     date: ?string,
 *     latitude: ?float,
 *     longitude: ?float,
 *     position: ?int,
 * }
 *
 * @psalm-type TripbookTrip = TripbookSyncTrip&array{
 *     photoCount: int,
 *     firstTakenAt: ?string,
 *     lastTakenAt: ?string,
 *     firstPhotoId: ?string,
 *     stopCount: int,
 *     shared: bool,
 * }
 *
 * @psalm-type TripbookTripDetails = TripbookSyncTrip&array{
 *     stops: list<TripbookSyncStop>,
 *     photos: list<TripbookSyncTripPhoto>,
 * }
 *
 * @psalm-type TripbookRouteSegment = array{
 *     kind: string,
 *     coordinates: list<list<float>>,
 * }
 *
 * @psalm-type TripbookRouteLeg = array{
 *     fromStopId: string,
 *     toStopId: string,
 *     kind: string,
 *     distanceM: int,
 *     durationS: ?int,
 * }
 *
 * @psalm-type TripbookPlaceVisit = array{
 *     tripId: string,
 *     tripName: string,
 *     stopId: string,
 *     date: ?string,
 * }
 *
 * @psalm-type TripbookStopPlace = array{
 *     stop: TripbookSyncStop,
 *     place: TripbookSyncPlace,
 * }
 *
 * @psalm-type TripbookCreatedStop = array{
 *     stop: TripbookSyncStop,
 *     place: ?TripbookSyncPlace,
 * }
 *
 * @psalm-type TripbookTripPlaces = array{
 *     places: list<TripbookSyncPlace>,
 *     suggestions: list<array{stopId: string, placeId: string}>,
 * }
 *
 * @psalm-type TripbookTripRoute = array{
 *     distanceM: int,
 *     segments: list<TripbookRouteSegment>,
 *     legs: list<TripbookRouteLeg>,
 * }
 *
 * @psalm-type TripbookTripShare = array{
 *     tripId: string,
 *     token: string,
 *     url: string,
 *     showMap: bool,
 *     showFigures: bool,
 *     showDays: bool,
 *     showNotes: bool,
 *     showPhotos: bool,
 *     createdAt: string,
 *     updatedAt: string,
 * }
 *
 * @psalm-type TripbookStopNaming = array{
 *     stops: list<TripbookSyncStop>,
 *     next: ?string,
 * }
 *
 * @psalm-type TripbookTripImport = array{
 *     added: int,
 *     restored: int,
 *     skipped: int,
 *     trip: TripbookSyncTrip,
 * }
 *
 * @psalm-type TripbookTripPhotoFile = array{
 *     photoId: string,
 *     fileId: int,
 *     path: string,
 *     synced: bool,
 * }
 *
 * @psalm-type TripbookTripPhotosMarkedSynced = array{
 *     marked: int,
 * }
 *
 * @psalm-type TripbookTripFolderSync = array{
 *     folderId: int,
 *     folderPath: string,
 *     pulled: int,
 *     moved: int,
 *     trip: TripbookSyncTrip,
 * }
 *
 * @psalm-type TripbookTripImmichSync = array{
 *     albumId: string,
 *     albumName: string,
 *     pulled: int,
 *     pushed: int,
 *     skipped: int,
 *     readOnly: bool,
 *     hasMore: bool,
 *     trip: TripbookSyncTrip,
 * }
 *
 * @psalm-type TripbookImmichStatus = array{
 *     configured: bool,
 *     connected: bool,
 *     publicUrl: ?string,
 *     serverVersion: ?string,
 * }
 *
 * @psalm-type TripbookImmichAlbum = array{
 *     id: string,
 *     name: string,
 *     assetCount: int,
 *     startDate: ?string,
 *     endDate: ?string,
 *     thumbnailAssetId: ?string,
 * }
 *
 * @psalm-type TripbookTripPhotoRefresh = array{
 *     updated: int,
 *     unchanged: int,
 *     missing: int,
 *     trip: TripbookTripDetails,
 * }
 *
 * @psalm-type TripbookTripGpxPreview = array{
 *     total: int,
 *     duplicateCount: int,
 * }
 *
 * @psalm-type TripbookTripGpxImport = array{
 *     added: int,
 *     trip: TripbookTripDetails,
 * }
 *
 * @psalm-type TripbookTripsMapPoint = array{
 *     lat: float,
 *     lon: float,
 *     name: ?string,
 * }
 *
 * @psalm-type TripbookTripsMapEntry = array{
 *     tripId: string,
 *     points: list<TripbookTripsMapPoint>,
 * }
 *
 * @psalm-type TripbookTripStatItem = array{
 *     id: string,
 *     name: string,
 *     startDate: ?string,
 *     endDate: ?string,
 *     year: ?int,
 *     month: ?int,
 *     days: int,
 *     dates: list<string>,
 *     daysByMonth: array<string, int>,
 *     distanceM: ?int,
 *     distanceEstimated: bool,
 *     stops: int,
 *     photos: int,
 *     planned: bool,
 *     shared: bool,
 *     coverPhotoId: ?string,
 *     firstPhotoId: ?string,
 *     linkedPlaceIds: list<string>,
 * }
 *
 * @psalm-type TripbookTripsStats = array{
 *     trips: list<TripbookTripStatItem>,
 *     visitedPlacesTotal: int,
 * }
 *
 * @psalm-type TripbookSyncTravel = array{
 *     placeId: string,
 *     durationS: ?int,
 *     distanceM: ?int,
 *     status: string,
 *     version: int,
 * }
 *
 * @psalm-type TripbookSyncSettings = array{
 *     home: ?array{lat: float, lon: float, label: ?string},
 *     photoFolder: string,
 *     matchRadiusM: int,
 *     version: int,
 * }
 *
 * @psalm-type TripbookChecklistItem = array{
 *     id: string,
 *     version: int,
 *     deleted: bool,
 *     createdAt: string,
 *     updatedAt: string,
 *     tripId: string,
 *     category: string,
 *     label: string,
 *     quantity: int,
 *     checked: bool,
 *     position: int,
 * }
 *
 * @psalm-type TripbookChecklistTemplateItem = array{
 *     category: string,
 *     label: string,
 *     quantity: int,
 * }
 *
 * @psalm-type TripbookChecklistTemplate = array{
 *     id: string,
 *     version: int,
 *     deleted: bool,
 *     createdAt: string,
 *     updatedAt: string,
 *     name: string,
 *     items: list<TripbookChecklistTemplateItem>,
 * }
 *
 * @psalm-type TripbookChecklistApplyResult = array{
 *     added: int,
 *     items: list<TripbookChecklistItem>,
 * }
 *
 * @psalm-type TripbookBookingAttachment = array{
 *     fileId: int,
 *     name: string,
 *     mime: ?string,
 *     size: ?int,
 *     etag: ?string,
 *     missing: bool,
 * }
 *
 * @psalm-type TripbookBooking = array{
 *     id: string,
 *     version: int,
 *     deleted: bool,
 *     createdAt: string,
 *     updatedAt: string,
 *     tripId: string,
 *     kind: 'lodging'|'flight'|'train'|'car'|'bus'|'ferry'|'activity'|'other',
 *     title: string,
 *     startDate: ?string,
 *     startTime: ?string,
 *     endDate: ?string,
 *     endTime: ?string,
 *     location: ?string,
 *     endLocation: ?string,
 *     provider: ?string,
 *     confirmationCode: ?string,
 *     url: ?string,
 *     notes: ?string,
 *     fileIds: list<int>,
 *     attachments: list<TripbookBookingAttachment>,
 *     position: int,
 * }
 *
 * @psalm-type TripbookExpense = array{
 *     id: string,
 *     version: int,
 *     deleted: bool,
 *     createdAt: string,
 *     updatedAt: string,
 *     tripId: string,
 *     category: 'lodging'|'transport'|'food'|'activity'|'shopping'|'other',
 *     title: string,
 *     amount: float,
 *     currency: string,
 *     date: ?string,
 *     notes: ?string,
 *     bookingId: ?string,
 *     fileIds: list<int>,
 *     attachments: list<TripbookBookingAttachment>,
 *     position: int,
 * }
 *
 * @psalm-type TripbookSyncPullPage = array{
 *     cursor: int,
 *     hasMore: bool,
 *     reset: bool,
 *     purgedVersion: int,
 *     changes: array{
 *         places: list<TripbookSyncPlace>,
 *         collections: list<TripbookSyncCollection>,
 *         memberships: list<TripbookSyncMembership>,
 *         photos: list<TripbookSyncPhoto>,
 *         categories: list<TripbookSyncCategory>,
 *         trips: list<TripbookSyncTrip>,
 *         stops: list<TripbookSyncStop>,
 *         tripPhotos: list<TripbookSyncTripPhoto>,
 *         checklistItems: list<TripbookChecklistItem>,
 *         checklistTemplates: list<TripbookChecklistTemplate>,
 *         bookings: list<TripbookBooking>,
 *         expenses: list<TripbookExpense>,
 *         travel: list<TripbookSyncTravel>,
 *         settings: ?TripbookSyncSettings,
 *     },
 *     deleted: array{
 *         places: list<string>,
 *         collections: list<string>,
 *         memberships: list<string>,
 *         photos: list<string>,
 *         categories: list<string>,
 *         trips: list<string>,
 *         stops: list<string>,
 *         tripPhotos: list<string>,
 *         checklistItems: list<string>,
 *         checklistTemplates: list<string>,
 *         bookings: list<string>,
 *         expenses: list<string>,
 *     },
 * }
 *
 * @psalm-type TripbookSyncFieldValue = string|int|float|bool|list<string>|list<int>|list<TripbookChecklistTemplateItem>|array<string, string>|null
 *
 * @psalm-type TripbookSyncMutation = array{
 *     mutationId: int,
 *     type: 'place'|'collection'|'membership'|'photo'|'category'|'trip'|'stop'|'tripPhoto'|'checklistItem'|'checklistTemplate'|'booking'|'expense',
 *     id: string,
 *     op: 'upsert'|'delete',
 *     baseVersion?: ?int,
 *     fields?: array<string, TripbookSyncFieldValue>,
 * }
 *
 * @psalm-type TripbookSyncValidationErrors = array{
 *     errors: array<string, string>,
 * }
 *
 * @psalm-type TripbookSyncMutationResult = array{
 *     mutationId: int,
 *     status: 'applied'|'conflict'|'rejected'|'expired',
 *     version: ?int,
 *     reason: ?string,
 *     conflictFields: list<string>,
 *     server: TripbookSyncPlace|TripbookSyncCollection|TripbookSyncMembership|TripbookSyncPhoto|TripbookSyncCategory|TripbookSyncTrip|TripbookSyncStop|TripbookSyncTripPhoto|TripbookChecklistItem|TripbookChecklistTemplate|TripbookBooking|TripbookExpense|TripbookSyncValidationErrors|null,
 *     replayed: bool,
 * }
 *
 * @psalm-type TripbookSyncPushResponse = array{
 *     results: list<TripbookSyncMutationResult>,
 *     lastMutationId: int,
 * }
 *
 * @psalm-type TripbookDeleted = array{
 *     id: string,
 *     version: int,
 * }
 *
 * @psalm-type TripbookGeocodeResult = array{
 *     lat: float,
 *     lon: float,
 *     label: string,
 * }
 *
 * @psalm-type TripbookPhotoSuggestion = array{
 *     thumbUrl: string,
 *     fullUrl: string,
 *     pageUrl: string,
 *     author: string,
 *     license: string,
 *     licenseUrl: string,
 * }
 *
 * @psalm-type TripbookAutofillDraft = array{
 *     name: string,
 *     latitude: ?float,
 *     longitude: ?float,
 *     locationText: ?string,
 *     category: string,
 *     description: ?string,
 *     tags: list<string>,
 *     link: ?string,
 *     photoSuggestions: list<TripbookPhotoSuggestion>,
 *     fieldSources: array<string, 'osm'|'wikipedia'|'wikidata'|'ai'>,
 * }
 *
 * @psalm-type TripbookAutofillSource = array{
 *     kind: 'osm'|'wikipedia'|'wikidata'|'ai'|'commons',
 *     url: ?string,
 * }
 *
 * @psalm-type TripbookAutofill = array{
 *     status: 'running'|'done'|'failed',
 *     draft: ?TripbookAutofillDraft,
 *     sources: list<TripbookAutofillSource>,
 * }
 *
 * @psalm-type TripbookAutofillStarted = array{
 *     id: string,
 * }
 *
 * @psalm-type TripbookPlaceImportCandidate = array{
 *     name: string,
 *     description: ?string,
 *     latitude: ?float,
 *     longitude: ?float,
 *     locationText: ?string,
 *     category: ?string,
 *     status: ?string,
 *     rating: ?int,
 *     link: ?string,
 *     tags: list<string>,
 *     duplicate: bool,
 *     duplicateOf: ?string,
 * }
 *
 * @psalm-type TripbookPlaceImportPreview = array{
 *     format: 'geojson'|'kml'|'gpx'|'csv'|'kmz'|'takeout',
 *     places: list<TripbookPlaceImportCandidate>,
 *     total: int,
 *     duplicateCount: int,
 *     skippedInvalid: int,
 *     skippedFiles: list<string>,
 * }
 *
 * @psalm-type TripbookPlaceImportResult = array{
 *     created: int,
 *     skipped: int,
 *     collectionFailed: int,
 *     placeIds: list<string>,
 * }
 *
 * @psalm-type TripbookError = array{
 *     message: string,
 *     errors: array<string, string>,
 * }
 *
 * @psalm-suppress UnusedClass only holds type aliases
 */
final class ResponseDefinitions {
}
