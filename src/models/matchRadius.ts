/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { t } from '../l10n.ts'

/** The limits the server sets to how near a place must be to a stop to be suggested for it, in metres. */
export const MIN_MATCH_RADIUS = 50
export const MAX_MATCH_RADIUS = 5000

/** What is wrong with the distance as typed; null when it can be saved. */
export function matchRadiusError(typed: string): string | null {
	const metres = Number(typed)
	const valid = typed.trim() !== '' && Number.isInteger(metres) && metres >= MIN_MATCH_RADIUS && metres <= MAX_MATCH_RADIUS
	return valid ? null : t('tripbook', 'Enter a whole number between {min} and {max}', { min: MIN_MATCH_RADIUS, max: MAX_MATCH_RADIUS })
}
