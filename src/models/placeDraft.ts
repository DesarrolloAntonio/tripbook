/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { CategoryKey, GeocodeResult, Place, PlaceFields, PlaceStatus } from '../api/types.ts'

import { MAX_LOCATION_TEXT_LENGTH } from './place.ts'

/** The place fields as the form edits them: text inputs hold '' where the place has null. */
export interface PlaceDraft {
	name: string
	description: string
	latitude: number | null
	longitude: number | null
	locationText: string
	category: CategoryKey
	status: PlaceStatus
	rating: number | null
	link: string
	sourceUrl: string
	tags: string[]
}

/** What the form saves: every field except the cover, which the photos tab sets. */
export type FormFields = Omit<PlaceFields, 'coverPhotoId'>

const LABEL_SEPARATOR = ', '

/** A new place, as the server would default it. */
export function emptyDraft(): PlaceDraft {
	return {
		name: '',
		description: '',
		latitude: null,
		longitude: null,
		locationText: '',
		category: 'general',
		status: 'planned',
		rating: null,
		link: '',
		sourceUrl: '',
		tags: [],
	}
}

export function draftOf(place: Place): PlaceDraft {
	return {
		name: place.name,
		description: place.description ?? '',
		latitude: place.latitude,
		longitude: place.longitude,
		locationText: place.locationText ?? '',
		category: place.category,
		status: place.status,
		rating: place.rating,
		link: place.link ?? '',
		sourceUrl: place.sourceUrl ?? '',
		tags: [...place.tags],
	}
}

function textOrNull(text: string): string | null {
	const trimmed = text.trim()
	return trimmed === '' ? null : trimmed
}

export function fieldsOf(draft: PlaceDraft): FormFields {
	return {
		...draft,
		name: draft.name.trim(),
		description: textOrNull(draft.description),
		locationText: textOrNull(draft.locationText),
		link: textOrNull(draft.link),
		sourceUrl: textOrNull(draft.sourceUrl),
	}
}

function isBlank<K extends keyof PlaceDraft>(draft: PlaceDraft, field: K): boolean {
	const value = draft[field]
	return Array.isArray(value) ? value.length === 0 : value === emptyDraft()[field]
}

/**
 * `draft` with `values` in the fields that are still blank (empty, or the new-place default),
 * so that suggestions never overwrite what the user entered.
 */
export function fillBlankFields(draft: PlaceDraft, values: Partial<PlaceDraft>): PlaceDraft {
	const filled = { ...draft }
	for (const field of Object.keys(values) as Array<keyof PlaceDraft>) {
		if (values[field] !== undefined && isBlank(draft, field)) {
			Object.assign(filled, { [field]: values[field] })
		}
	}
	return filled
}

function sameValue(a: PlaceDraft[keyof PlaceDraft], b: PlaceDraft[keyof PlaceDraft]): boolean {
	return Array.isArray(a) && Array.isArray(b)
		? a.length === b.length && a.every((item, index) => item === b[index])
		: a === b
}

/** The fields of `draft` that differ from `base`: what the user changed since the form loaded. */
export function changedFields(draft: PlaceDraft, base: PlaceDraft): Partial<PlaceDraft> {
	const changed: Partial<PlaceDraft> = {}
	for (const field of Object.keys(draft) as Array<keyof PlaceDraft>) {
		if (!sameValue(draft[field], base[field])) {
			Object.assign(changed, { [field]: draft[field] })
		}
	}
	return changed
}

/** "Eiffel Tower, Avenue Anatole France, Paris, France" → the name and the address after it. */
function splitLabel(label: string): { name: string, address: string } {
	const [name = '', ...address] = label.split(LABEL_SEPARATOR)
	// Long addresses lose their most specific parts first; the country stays.
	while (address.join(LABEL_SEPARATOR).length > MAX_LOCATION_TEXT_LENGTH) {
		address.shift()
	}
	return { name, address: address.join(LABEL_SEPARATOR) }
}

/** The changes that put `draft` at a search result: its coordinates and address, and its name while none is typed. */
export function locationPatch(draft: PlaceDraft, result: GeocodeResult): Partial<PlaceDraft> {
	const { name, address } = splitLabel(result.label)
	const patch: Partial<PlaceDraft> = { latitude: result.lat, longitude: result.lon, locationText: address }
	if (isBlank(draft, 'name')) {
		patch.name = name
	}
	return patch
}
