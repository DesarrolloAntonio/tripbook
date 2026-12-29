/*!
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Category, Collection, Membership, Photo, Place, PlaceSummary, Stats, Stop, Trip, TripPhoto, TripSummary } from '../../src/api/types.ts'

const CREATED_AT = '2026-11-25T10:00:00+00:00'

export function aPlace(overrides: Partial<Place> = {}): Place {
	return {
		id: 'place-1',
		version: 1,
		deleted: false,
		createdAt: CREATED_AT,
		updatedAt: CREATED_AT,
		name: 'Eiffel Tower',
		description: null,
		latitude: 48.8584,
		longitude: 2.2945,
		locationText: 'Paris, France',
		category: 'place',
		status: 'planned',
		rating: null,
		link: null,
		sourceUrl: null,
		tags: [],
		coverPhotoId: null,
		...overrides,
	}
}

export function aPhoto(overrides: Partial<Photo> = {}): Photo {
	return {
		id: 'photo-1',
		version: 1,
		deleted: false,
		createdAt: CREATED_AT,
		updatedAt: CREATED_AT,
		placeId: 'place-1',
		position: 0,
		caption: null,
		attribution: null,
		sourceUrl: null,
		fileId: 10,
		mime: 'image/jpeg',
		...overrides,
	}
}

export function aSummary(overrides: Partial<PlaceSummary> = {}): PlaceSummary {
	return { ...aPlace(), travel: null, ...overrides }
}

/** `count` summaries with distinct ids starting after `offset`. */
export function summaries(count: number, offset = 0): PlaceSummary[] {
	return Array.from({ length: count }, (_, index) => aSummary({ id: `place-${offset + index + 1}` }))
}

export function aCollection(overrides: Partial<Collection> = {}): Collection {
	return {
		id: 'collection-1',
		version: 1,
		deleted: false,
		createdAt: CREATED_AT,
		updatedAt: CREATED_AT,
		name: 'Capitals',
		description: null,
		...overrides,
	}
}

export function aCategory(overrides: Partial<Category> = {}): Category {
	return {
		id: 'category-1',
		version: 1,
		deleted: false,
		createdAt: CREATED_AT,
		updatedAt: CREATED_AT,
		name: 'Restaurants',
		icon: 'silverware-fork-knife',
		color: 'red',
		...overrides,
	}
}

export function aMembership(overrides: Partial<Membership> = {}): Membership {
	return {
		id: 'membership-1',
		version: 1,
		deleted: false,
		createdAt: CREATED_AT,
		updatedAt: CREATED_AT,
		placeId: 'place-1',
		collectionId: 'collection-1',
		...overrides,
	}
}

export function someStats(overrides: Partial<Stats> = {}): Stats {
	return {
		all: 12,
		planned: 8,
		visited: 4,
		categories: { place: 7, hotel: 3, route: 2 },
		collections: { 'collection-1': 5 },
		...overrides,
	}
}

export function aTrip(overrides: Partial<Trip> = {}): Trip {
	return {
		id: 'trip-1',
		version: 1,
		deleted: false,
		createdAt: CREATED_AT,
		updatedAt: CREATED_AT,
		name: 'Iceland',
		startDate: null,
		endDate: null,
		notes: null,
		dayNotes: null,
		coverPhotoId: null,
		budgetAmount: null,
		budgetCurrency: null,
		source: null,
		...overrides,
	}
}

export function aTripSummary(overrides: Partial<TripSummary> = {}): TripSummary {
	return {
		...aTrip(),
		photoCount: 0,
		firstTakenAt: null,
		lastTakenAt: null,
		firstPhotoId: null,
		stopCount: 0,
		shared: false,
		...overrides,
	}
}

export function aTripPhoto(overrides: Partial<TripPhoto> = {}): TripPhoto {
	return {
		id: 'trip-photo-1',
		version: 1,
		deleted: false,
		createdAt: CREATED_AT,
		updatedAt: CREATED_AT,
		tripId: 'trip-1',
		fileId: 42,
		externalSource: null,
		externalId: null,
		takenAt: '2026-08-12T10:00:00',
		latitude: null,
		longitude: null,
		stopId: null,
		hidden: false,
		...overrides,
	}
}

export function aStop(overrides: Partial<Stop> = {}): Stop {
	return {
		id: 'stop-1',
		version: 1,
		deleted: false,
		createdAt: CREATED_AT,
		updatedAt: CREATED_AT,
		tripId: 'trip-1',
		name: null,
		placeId: null,
		match: null,
		note: null,
		date: null,
		latitude: null,
		longitude: null,
		position: null,
		...overrides,
	}
}
