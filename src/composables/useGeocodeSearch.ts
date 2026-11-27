/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { t } from '@nextcloud/l10n'
import { geocode } from '../api/geocode.ts'
import { reportError } from '../reportError.ts'
import { useDebouncedLookup } from './useDebouncedLookup.ts'

/** The geocoder is a shared public service: ask once typing stops, and not for a letter or two. */
export const GEOCODE_DEBOUNCE_MS = 500

const MIN_QUERY_LENGTH = 3

/** Places and addresses matching what is typed, from the server's geocoder. */
export function useGeocodeSearch() {
	const { results, pending, request } = useDebouncedLookup(geocode, GEOCODE_DEBOUNCE_MS, (error) => {
		reportError(t('tripbook', 'Could not search for the place'), error)
	})

	function search(query: string): void {
		const trimmed = query.trim()
		request(trimmed.length >= MIN_QUERY_LENGTH ? trimmed : '')
	}

	return { results, searching: pending, search }
}
