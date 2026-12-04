/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { t } from '@nextcloud/l10n'
import { geocode } from '../api/geocode.ts'
import { reportError } from '../reportError.ts'
import { useDebouncedLookup } from './useDebouncedLookup.ts'

/** The geocoder is a shared service: ask once typing stops, and not for a letter or two. */
export const GEOCODE_DEBOUNCE_MS = 500

const MIN_QUERY_LENGTH = 3

/**
 * Places and addresses matching what is typed, from the server's geocoder. Without `asYouType`
 * (a public geocoder whose usage policy forbids autocomplete) only `submit` searches.
 */
export function useGeocodeSearch(asYouType: boolean) {
	const { results, pending, request, requestNow } = useDebouncedLookup(geocode, GEOCODE_DEBOUNCE_MS, (error) => {
		reportError(t('tripbook', 'Could not search for the place'), error)
	})
	let typed = ''

	function type(query: string): void {
		typed = query.trim()
		if (asYouType) {
			request(searchable(typed))
		}
	}

	function submit(): void {
		requestNow(searchable(typed))
	}

	return { results, searching: pending, type, submit }
}

/** `query`, or '' (no search) for a letter or two. */
function searchable(query: string): string {
	return query.length >= MIN_QUERY_LENGTH ? query : ''
}
