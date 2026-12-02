/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { LocationQuery } from 'vue-router'
import type { PlaceFilter } from '../api/places.ts'

import { PLACE_SORTS, PLACE_STATUSES, SORT_ORDERS } from '../api/types.ts'
import { isCategoryKey } from './category.ts'
import { MAX_RATING, MIN_RATING } from './place.ts'

/*
 * The places filter lives in the URL query (shareable, survives a reload, shared by grid and
 * map). Values that are missing or invalid in the URL mean "not filtered".
 */

/** One key of the URL query: missing, a value, or several values for a repeated key. */
type QueryValue = LocationQuery[string] | undefined

/** The URL query is a flat string map with these keys; `maxDrive` is in seconds. */
export type PlaceRouteQuery = Partial<Record<'search' | 'category' | 'status' | 'tag' | 'collection' | 'minRating' | 'maxDrive' | 'sort' | 'order', string>>

/** The filters (as opposed to the sort), in the order they are shown as chips. */
export const FILTER_KEYS = ['search', 'category', 'status', 'minRating', 'tag', 'collection', 'maxDriveSeconds'] as const

export type FilterKey = typeof FILTER_KEYS[number]

export function activeFilterKeys(filter: PlaceFilter): FilterKey[] {
	return FILTER_KEYS.filter((key) => filter[key] !== undefined)
}

/** How many active filters are chosen in the filters popover; the search has its own field. */
export function countPopoverFilters(filter: PlaceFilter): number {
	return activeFilterKeys(filter).filter((key) => key !== 'search').length
}

export function withoutFilter(filter: PlaceFilter, key: FilterKey): PlaceFilter {
	return { ...filter, [key]: undefined }
}

export function parsePlaceQuery(query: LocationQuery): PlaceFilter {
	return withoutUnset({
		search: text(query.search),
		category: categoryKey(query.category),
		status: oneOf(query.status, PLACE_STATUSES),
		tag: text(query.tag),
		collection: text(query.collection),
		minRating: integerIn(query.minRating, MIN_RATING, MAX_RATING),
		maxDriveSeconds: integerIn(query.maxDrive, 0, Number.MAX_SAFE_INTEGER),
		sort: oneOf(query.sort, PLACE_SORTS),
		order: oneOf(query.order, SORT_ORDERS),
	})
}

export function toRouteQuery(filter: PlaceFilter): PlaceRouteQuery {
	return withoutUnset({
		search: filter.search,
		category: filter.category,
		status: filter.status,
		tag: filter.tag,
		collection: filter.collection,
		minRating: filter.minRating?.toString(),
		maxDrive: filter.maxDriveSeconds?.toString(),
		sort: filter.sort,
		order: filter.order,
	})
}

export function samePlaceQuery(a: PlaceFilter, b: PlaceFilter): boolean {
	return canonical(a) === canonical(b)
}

/** The filter as a string that does not depend on the order of its keys. */
function canonical(filter: PlaceFilter): string {
	return JSON.stringify(Object.entries(toRouteQuery(filter)).sort(([a], [b]) => a.localeCompare(b)))
}

/** A repeated URL key (an array) is not a valid single-value filter. */
function text(value: QueryValue): string | undefined {
	return typeof value === 'string' && value !== '' ? value : undefined
}

function categoryKey(value: QueryValue): string | undefined {
	const raw = text(value)
	return raw !== undefined && isCategoryKey(raw) ? raw : undefined
}

function oneOf<T extends string>(value: QueryValue, allowed: readonly T[]): T | undefined {
	return allowed.find((candidate) => candidate === value)
}

function integerIn(value: QueryValue, min: number, max: number): number | undefined {
	const raw = text(value)
	if (raw === undefined || !/^\d+$/.test(raw)) {
		return undefined
	}
	const number = Number(raw)
	return number >= min && number <= max ? number : undefined
}

function withoutUnset<T extends object>(object: T): T {
	return Object.fromEntries(Object.entries(object).filter(([, value]) => value !== undefined)) as T
}
