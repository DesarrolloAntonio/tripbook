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
 * }
 *
 * @psalm-type TripbookSyncTripPhoto = array{
 *     id: string,
 *     version: int,
 *     deleted: bool,
 *     createdAt: string,
 *     updatedAt: string,
 *     tripId: string,
 *     fileId: int,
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
 * @psalm-type TripbookPublicStop = array{
 *     id: string,
 *     name: ?string,
 *     placeName: ?string,
 *     note: ?string,
 *     date: ?string,
 *     latitude: ?float,
 *     longitude: ?float,
 *     position: ?int,
 * }
 *
 * @psalm-type TripbookPublicPhoto = array{
 *     id: string,
 *     takenAt: ?string,
 *     latitude: ?float,
 *     longitude: ?float,
 *     stopId: ?string,
 * }
 *
 * @psalm-type TripbookPublicFigures = array{
 *     days: int,
 *     stops: int,
 *     photos: int,
 *     distanceM: ?int,
 * }
 *
 * @psalm-type TripbookPublicTrip = array{
 *     token: string,
 *     name: string,
 *     startDate: ?string,
 *     endDate: ?string,
 *     notes: ?string,
 *     dayNotes: ?array<string, string>,
 *     coverPhotoId: ?string,
 *     showMap: bool,
 *     showFigures: bool,
 *     showDays: bool,
 *     showNotes: bool,
 *     showPhotos: bool,
 *     figures: ?TripbookPublicFigures,
 *     stops: list<TripbookPublicStop>,
 *     photos: list<TripbookPublicPhoto>,
 *     route: ?TripbookTripRoute,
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
 * @psalm-type TripbookSyncPullPage = array{
 *     cursor: int,
 *     hasMore: bool,
 *     reset: bool,
 *     changes: array{
 *         places: list<TripbookSyncPlace>,
 *         collections: list<TripbookSyncCollection>,
 *         memberships: list<TripbookSyncMembership>,
 *         photos: list<TripbookSyncPhoto>,
 *         categories: list<TripbookSyncCategory>,
 *         trips: list<TripbookSyncTrip>,
 *         stops: list<TripbookSyncStop>,
 *         tripPhotos: list<TripbookSyncTripPhoto>,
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
 *     },
 * }
 *
 * @psalm-type TripbookSyncMutation = array{
 *     mutationId: int,
 *     type: string,
 *     id: string,
 *     op: string,
 *     baseVersion: ?int,
 *     fields?: array<string, mixed>,
 * }
 *
 * @psalm-type TripbookSyncMutationResult = array{
 *     mutationId: int,
 *     status: string,
 *     version: ?int,
 *     reason: ?string,
 *     conflictFields: list<string>,
 *     server: ?array<string, mixed>,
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
 * @psalm-type TripbookError = array{
 *     message: string,
 *     errors: array<string, string>,
 * }
 *
 * @psalm-suppress UnusedClass only holds type aliases
 */
final class ResponseDefinitions {
}
