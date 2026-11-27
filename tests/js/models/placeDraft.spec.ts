/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'
import { changedFields, draftOf, emptyDraft, fieldsOf, fillBlankFields, locationPatch } from '../../../src/models/placeDraft.ts'
import { aPlace } from '../fixtures.ts'

describe('placeDraft', () => {
	it('edits the writable fields of a place, with empty text for missing values', () => {
		const draft = draftOf(aPlace({ description: null, link: 'https://tower.example', tags: ['iron'] }))

		expect(draft).toMatchObject({ name: 'Eiffel Tower', description: '', link: 'https://tower.example', sourceUrl: '', tags: ['iron'] })
		expect(draft).not.toHaveProperty('coverPhotoId')
	})

	it('sends trimmed values and empty text as null', () => {
		const fields = fieldsOf({ ...emptyDraft(), name: '  Louvre ', link: ' ', locationText: ' Paris ' })

		expect(fields).toMatchObject({ name: 'Louvre', link: null, sourceUrl: null, description: null, locationText: 'Paris' })
	})

	it('fills only the fields that are still blank', () => {
		const typed = { ...emptyDraft(), name: 'My tower', tags: ['mine'] }

		const filled = fillBlankFields(typed, { name: 'Eiffel Tower', description: 'Iron lattice tower', category: 'place', tags: ['landmark'] })

		expect(filled).toMatchObject({ name: 'My tower', description: 'Iron lattice tower', category: 'place', tags: ['mine'] })
	})

	it('does not fill a category the user chose', () => {
		const chosen = { ...emptyDraft(), category: 'hotel' as const }

		expect(fillBlankFields(chosen, { category: 'place' }).category).toBe('hotel')
	})

	it('lists only the fields that differ from the base, tags compared by content', () => {
		const base = draftOf(aPlace({ tags: ['iron'], rating: 3 }))

		const changed = changedFields({ ...base, tags: ['iron'], description: 'Tall' }, base)

		expect(changed).toEqual({ description: 'Tall' })
		expect(changedFields({ ...base, tags: ['iron', 'paris'] }, base)).toEqual({ tags: ['iron', 'paris'] })
	})

	it('takes the coordinates and the address of a search result, and its name while none is typed', () => {
		const result = { lat: 48.8584, lon: 2.2945, label: 'Eiffel Tower, Avenue Anatole France, Paris, France' }

		expect(locationPatch(emptyDraft(), result)).toEqual({
			latitude: 48.8584,
			longitude: 2.2945,
			locationText: 'Avenue Anatole France, Paris, France',
			name: 'Eiffel Tower',
		})
		expect(locationPatch({ ...emptyDraft(), name: 'My tower' }, result)).not.toHaveProperty('name')
	})

	it('keeps the address of a long search result within the location text limit', () => {
		const label = ['Tower', ...Array.from({ length: 40 }, (_, index) => `Street segment ${index}`), 'France'].join(', ')

		const { locationText } = locationPatch(emptyDraft(), { lat: 1, lon: 2, label })

		expect(locationText?.length).toBeLessThanOrEqual(255)
		expect(locationText).toMatch(/France$/)
	})
})
