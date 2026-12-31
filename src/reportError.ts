/*!
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { showError, showInfo } from '@nextcloud/dialogs'
import { ApiError, conflictingEntity } from './api/http.ts'
import { t } from './l10n.ts'
import { logger } from './logger.ts'

/** Tells the user that an action failed (`message` is translated) and logs the cause. */
export function reportError(message: string, error: unknown): void {
	logger.error(message, { error })
	showError(message)
}

/**
 * Tells the user that saving entity `id` failed, unless it was changed elsewhere: the store then
 * took the server's version (on the 412) and the user only learns that it is shown now.
 */
export function reportSaveError(message: string, error: unknown, id: string): void {
	if (conflictingEntity(error, id) === undefined) {
		reportError(message, error)
	} else {
		showInfo(t('tripbook', 'Updated elsewhere, showing the latest version'))
	}
}

/** Why the server refused an imported file, by the text it answers, where the user can do something about it. */
const IMPORT_PROBLEMS = new Map<string, () => string>([
	['At most 500 places per import', () => t('tripbook', 'This file has more than 500 places. Split it and import it in parts.')],
	['No saved places found in this archive', () => t('tripbook', 'No saved places were found in this archive. In Google Takeout, select “Maps (your places)” and “Saved”.')],
	['Archive is too large (maximum 10 MB)', () => t('tripbook', 'This archive is too large (maximum 10 MB).')],
	['Archive contains too many entries (maximum 200)', () => t('tripbook', 'This archive has too many files (maximum 200). Export only Maps (your places) and Saved in Google Takeout.')],
	['Archive uncompressed content exceeds the 15 MB limit', () => t('tripbook', 'This archive is too large when unpacked (maximum 15 MB). Export only Maps (your places) and Saved in Google Takeout.')],
	['At most 200 waypoints per import', () => t('tripbook', 'This GPX file has more than 200 waypoints. Split it and import it in parts.')],
	['No waypoints found in this GPX file', () => t('tripbook', 'This GPX file has no waypoints.')],
	['Waypoint coordinates are out of range', () => t('tripbook', 'A waypoint of this GPX file has wrong coordinates, so nothing was imported.')],
	['Waypoint is missing valid coordinates', () => t('tripbook', 'A waypoint of this GPX file has wrong coordinates, so nothing was imported.')],
])

/** The texts of the server that `importProblem` knows, for the test that compares them with its source. */
export const KNOWN_IMPORT_PROBLEMS = [...IMPORT_PROBLEMS.keys()]

/** The reason why a file could not be imported, or `fallback` when it is not one the user can solve. */
export function importProblem(error: unknown, fallback: string): string {
	const reason = error instanceof ApiError ? Object.values(error.errors ?? {})[0] : undefined
	return (reason !== undefined ? IMPORT_PROBLEMS.get(reason)?.() : undefined) ?? fallback
}
