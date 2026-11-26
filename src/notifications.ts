/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { showError } from '@nextcloud/dialogs'
import { logger } from './logger.ts'

/** Tells the user that an action failed (`message` is translated) and logs the cause. */
export function reportError(message: string, error: unknown): void {
	logger.error(message, { error })
	showError(message)
}
