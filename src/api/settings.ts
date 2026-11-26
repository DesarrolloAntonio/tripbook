/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Settings, SettingsChanges } from './types.ts'

import { ocsData } from './http.ts'

export function getSettings(): Promise<Settings> {
	return ocsData('GET', '/settings')
}

/** Changes the given settings; a changed home queues the recalculation of all drive times. */
export function updateSettings(changes: SettingsChanges): Promise<Settings> {
	return ocsData('PUT', '/settings', { body: changes })
}
