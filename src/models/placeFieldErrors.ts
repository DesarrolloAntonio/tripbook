/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { t } from '@nextcloud/l10n'

/** Where the form shows an error: the coordinates share one place, "location". */
export type FormErrorField = 'name' | 'location' | 'locationText' | 'category' | 'status' | 'rating' | 'tags' | 'link' | 'sourceUrl' | 'description'

export type FieldErrors = Partial<Record<FormErrorField, string>>

/** The form field that shows the error of each API field (the coordinates show as the location). */
const FORM_FIELD_OF: Record<string, FormErrorField> = {
	name: 'name',
	latitude: 'location',
	longitude: 'location',
	locationText: 'locationText',
	category: 'category',
	status: 'status',
	rating: 'rating',
	tags: 'tags',
	link: 'link',
	sourceUrl: 'sourceUrl',
	description: 'description',
}

/** The server explains in English for API clients; the form says what to do, translated. */
function messageFor(field: FormErrorField): string {
	const messages: Record<FormErrorField, string> = {
		name: t('tripbook', 'Enter a name of up to 255 characters'),
		location: t('tripbook', 'Choose the location again: the coordinates are not valid'),
		locationText: t('tripbook', 'Use at most 255 characters'),
		category: t('tripbook', 'Choose one of the categories'),
		status: t('tripbook', 'Choose planned or visited'),
		rating: t('tripbook', 'Choose from 1 to 5 stars'),
		tags: t('tripbook', 'Use up to 50 different tags of up to 64 characters'),
		link: t('tripbook', 'Enter a web address starting with http:// or https://'),
		sourceUrl: t('tripbook', 'Enter a web address starting with http:// or https://'),
		description: t('tripbook', 'The description is too long'),
	}
	return messages[field]
}

/** The messages to show next to the form fields, for the `errors` of a 400 response. */
export function fieldErrorMessages(errors: Record<string, string>): FieldErrors {
	const messages: FieldErrors = {}
	for (const apiField of Object.keys(errors)) {
		const field = FORM_FIELD_OF[apiField]
		if (field !== undefined) {
			messages[field] = messageFor(field)
		}
	}
	return messages
}
