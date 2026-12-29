/*!
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { LocationQuery } from 'vue-router'
import type { PlaceFilter } from '../api/places.ts'

import { PLACE_SORTS, PLACE_STATUSES, SORT_ORDERS } from '../api/types.ts'
import { isCategoryKey } from './category.ts'
import { MAX_RATING, MIN_RATING } from './place.ts'
import { sameTag } from './tags.ts'

/*
 * The places filter lives in the URL query (shareable, survives a reload, shared by grid and
 * map). Values that are missing or invalid in the URL mean "not filtered". Multiple tags are
 * stored as repeated `tag` query parameters (?tag=a&tag=b), keeping single-tag URLs (?tag=a)
 * backward-compatible.
 */

/** One key of the URL query: missing, a value, or several values for a repeated key. */
type QueryValue = LocationQuery[string] | undefined

/** The URL query map; `tag` may be repeated for multi-tag filtering, and `maxDrive` is in seconds. */
export type PlaceRouteQuery = Partial<Record<'search' | 'category' | 'status' | 'collection' | 'minRating' | 'maxDrive' | 'sort' | 'order', string>> & {
	tag?: string | string[]
}

/** The filters (as opposed to the sort), in the order they are shown as chips. */
export const FILTER_KEYS = ['search', 'category', 'status', 'minRating', 'tags', 'collection', 'maxDriveSeconds'] as const

export type FilterKey = typeof FILTER_KEYS[number]

export function activeFilterKeys(filter: PlaceFilter): FilterKey[] {
	return FILTER_KEYS.filter((key) => {
		const value = filter[key]
		return value !== undefined && (!Array.isArray(value) || value.length > 0)
	})
}

/** How many active filters are chosen in the filters popover; the search has its own field. */
export function countPopoverFilters(filter: PlaceFilter): number {
	return activeFilterKeys(filter)
		.filter((key) => key !== 'search')
		.reduce((total, key) => total + (key === 'tags' ? (filter.tags?.length ?? 0) : 1), 0)
}

/** Removes a filter, or when `key === 'tags'` and `tagValue` is given, only that tag. */
export function withoutFilter(filter: PlaceFilter, key: FilterKey, tagValue?: string): PlaceFilter {
	if (key === 'tags' && tagValue !== undefined) {
		const remaining = (filter.tags ?? []).filter((tag) => !sameTag(tag, tagValue))
		return { ...filter, tags: remaining.length > 0 ? remaining : undefined }
	}
	return { ...filter, [key]: undefined }
}

export function parsePlaceQuery(query: LocationQuery): PlaceFilter {
	return withoutUnset({
		search: text(query.search),
		category: categoryKey(query.category),
		status: oneOf(query.status, PLACE_STATUSES),
		tags: tagList(query.tag),
		collection: text(query.collection),
		minRating: integerIn(query.minRating, MIN_RATING, MAX_RATING),
		maxDriveSeconds: integerIn(query.maxDrive, 0, Number.MAX_SAFE_INTEGER),
		sort: oneOf(query.sort, PLACE_SORTS),
		order: oneOf(query.order, SORT_ORDERS),
	})
}

export function toRouteQuery(filter: PlaceFilter): PlaceRouteQuery {
	const tags = normalizeTags(filter.tags)
	return withoutUnset({
		search: filter.search,
		category: filter.category,
		status: filter.status,
		tag: tags === undefined ? undefined : (tags.length === 1 ? tags[0] : tags),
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

/** The filter as a string that does not depend on the order of its keys or tags. */
function canonical(filter: PlaceFilter): string {
	const route = toRouteQuery(filter)
	const entries = Object.entries(route)
		.map(([key, value]): [string, string | string[] | undefined] => {
			if (key === 'tag' && Array.isArray(value)) {
				return [key, [...value].sort((x, y) => x.localeCompare(y))]
			}
			return [key, value]
		})
		.sort(([a], [b]) => a.localeCompare(b))
	return JSON.stringify(entries)
}

/** A repeated URL key (an array) is not a valid single-value filter. */
function text(value: QueryValue): string | undefined {
	return typeof value === 'string' && value !== '' ? value : undefined
}

function tagList(value: QueryValue): string[] | undefined {
	if (typeof value === 'string') {
		return normalizeTags([value])
	}
	if (Array.isArray(value)) {
		return normalizeTags(value.filter((entry): entry is string => typeof entry === 'string'))
	}
	return undefined
}

function normalizeTags(values: string[] | undefined): string[] | undefined {
	if (values === undefined) {
		return undefined
	}
	const unique: string[] = []
	for (const raw of values) {
		const trimmed = raw.trim()
		if (trimmed !== '' && !unique.some((existing) => sameTag(existing, trimmed))) {
			unique.push(trimmed)
		}
	}
	return unique.length > 0 ? unique : undefined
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
