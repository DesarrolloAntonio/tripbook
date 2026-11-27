/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { showError, showInfo } from '@nextcloud/dialogs'
import { t } from '@nextcloud/l10n'
import { conflictingEntity } from './api/http.ts'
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
