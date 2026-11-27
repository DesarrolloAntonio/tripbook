/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { distanceInMeters } from './geo.ts'

/** Places with similar names closer than this are probably the same place. */
export const DUPLICATE_RADIUS_METERS = 1000

/** What the duplicate rule compares: a name and, when known, the coordinates. */
export interface NamedLocation {
	name: string
	latitude: number | null
	longitude: number | null
}

/** Lowercase, without accents and punctuation, single spaces: "Café-de  Flore!" → "cafe de flore". */
export function normalizeName(name: string): string {
	return name
		.normalize('NFD')
		.replace(/\p{M}/gu, '')
		.toLowerCase()
		.replace(/[\p{P}\p{S}]/gu, ' ')
		.replace(/\s+/g, ' ')
		.trim()
}

/** Equal, or one contains the other, once normalized and without spaces ("Saint-Malo" = "Saintmalo"). */
export function namesAreSimilar(a: string, b: string): boolean {
	const compactA = normalizeName(a).replaceAll(' ', '')
	const compactB = normalizeName(b).replaceAll(' ', '')
	if (compactA === '' || compactB === '') {
		return false
	}
	return compactA.includes(compactB) || compactB.includes(compactA)
}

function isLocated(place: NamedLocation): place is NamedLocation & { latitude: number, longitude: number } {
	return place.latitude !== null && place.longitude !== null
}

/**
 * Whether `candidate` (a place about to be created) may be `existing` again: similar names and
 * within DUPLICATE_RADIUS_METERS, or any similar name while the candidate has no coordinates yet.
 */
export function isPossibleDuplicate(existing: NamedLocation, candidate: NamedLocation): boolean {
	if (!namesAreSimilar(existing.name, candidate.name)) {
		return false
	}
	if (!isLocated(candidate)) {
		return true
	}
	if (!isLocated(existing)) {
		return false
	}
	const distance = distanceInMeters(
		{ lat: existing.latitude, lon: existing.longitude },
		{ lat: candidate.latitude, lon: candidate.longitude },
	)
	return distance <= DUPLICATE_RADIUS_METERS
}
