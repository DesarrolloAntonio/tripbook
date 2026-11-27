/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { AutofillDraft, AutofillSource, FieldSource } from '../api/types.ts'
import type { PlaceDraft } from './placeDraft.ts'

import { t } from '@nextcloud/l10n'

/** A form field the autofill filled in, and where its value came from. */
export interface FilledField {
	field: keyof PlaceDraft
	label: string
	source: FieldSource
}

/** The autofill's values as form values; what the autofill does not know is left out. */
export function placeValuesOf(draft: AutofillDraft): Partial<PlaceDraft> {
	return {
		name: draft.name,
		latitude: draft.latitude ?? undefined,
		longitude: draft.longitude ?? undefined,
		locationText: draft.locationText ?? undefined,
		category: draft.category,
		description: draft.description ?? undefined,
		tags: draft.tags,
		link: draft.link ?? undefined,
	}
}

/** The label of each field the user can recognise; the longitude shows as part of the location. */
function fieldLabels(): Partial<Record<keyof PlaceDraft, string>> {
	return {
		name: t('tripbook', 'Name'),
		latitude: t('tripbook', 'Location'),
		locationText: t('tripbook', 'Address or area'),
		category: t('tripbook', 'Category'),
		description: t('tripbook', 'Description'),
		tags: t('tripbook', 'Tags'),
		link: t('tripbook', 'Website'),
	}
}

/** The fields among `fields` to tell the user about, each with the source of its value. */
export function filledFieldsOf(fields: Array<keyof PlaceDraft>, draft: AutofillDraft): FilledField[] {
	const labels = fieldLabels()
	return fields.flatMap((field) => {
		const label = labels[field]
		const source = draft.fieldSources[field]
		return label !== undefined && source !== undefined ? [{ field, label, source }] : []
	})
}

/** The name of a source; undefined for the AI when the user's server has none (nothing to credit). */
export function sourceName(kind: AutofillSource['kind'], aiAvailable: boolean): string | undefined {
	const names: Record<AutofillSource['kind'], string | undefined> = {
		osm: t('tripbook', 'OSM'),
		wikipedia: t('tripbook', 'Wikipedia'),
		wikidata: t('tripbook', 'Wikidata'),
		commons: t('tripbook', 'Wikimedia Commons'),
		ai: aiAvailable ? t('tripbook', 'AI') : undefined,
	}
	return names[kind]
}
