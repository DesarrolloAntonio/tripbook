/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

export const RouteName = {
	Places: 'places',
	Map: 'map',
	Place: 'place',
	/** A place opened over the map. */
	MapPlace: 'map-place',
	NewPlace: 'place-new',
	Collection: 'collection',
} as const

export type RouteName = typeof RouteName[keyof typeof RouteName]
