/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Autofill, AutofillStarted } from './types.ts'

import { ocsData, path } from './http.ts'

/** Starts drafting a place from its name; poll {@link getAutofill} with the returned id. */
export function startAutofill(query: string, lang?: string): Promise<AutofillStarted> {
	return ocsData('POST', '/autofill', { body: { query, lang } })
}

export function getAutofill(id: string): Promise<Autofill> {
	return ocsData('GET', path`/autofill/${id}`)
}
