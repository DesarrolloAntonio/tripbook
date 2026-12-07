/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Place, Stop, TripPlaces } from '../api/types.ts'
import type { PlaceDraft } from './placeDraft.ts'
import type { TripStop } from './tripStops.ts'

/** The place of a stop as the trip shows it: the one it was at, or the one it probably was at. */
export interface StopPlaceLink {
	kind: 'confirmed' | 'suggested'
	place: Place
}

/** What the user decides about the place of a stop; `undecide` takes a decision back. */
export type StopPlaceDecision
	= | { kind: 'confirm' | 'reject', stop: Stop, placeId: string }
		| { kind: 'undecide', stop: Stop }

function placeIdOf(stop: Stop, places: TripPlaces): string | null {
	if (stop.match === null) {
		return places.suggestions.find((suggestion) => suggestion.stopId === stop.id)?.placeId ?? null
	}
	return stop.match === 'confirmed' ? stop.placeId : null
}

/** Null for a stop without a place: none is near, the user said no, or the places are not known yet. */
export function placeOfStop(stop: Stop, places: TripPlaces | null): StopPlaceLink | null {
	if (places === null) {
		return null
	}
	const placeId = placeIdOf(stop, places)
	const place = places.places.find((candidate) => candidate.id === placeId)
	return place === undefined ? null : { kind: stop.match === null ? 'suggested' : 'confirmed', place }
}

/** As precise as a place needs: about a decimetre. */
const COORDINATE_DECIMALS = 6

function rounded(coordinate: number): number {
	return Number(coordinate.toFixed(COORDINATE_DECIMALS))
}

/** What a stop tells about the place it was at: its name, where it was, and that the user was there. */
export function draftOfStop(stop: TripStop): Partial<PlaceDraft> {
	return {
		name: stop.stop.name ?? '',
		status: 'visited',
		...(stop.position === null ? {} : { latitude: rounded(stop.position.lat), longitude: rounded(stop.position.lon) }),
	}
}
