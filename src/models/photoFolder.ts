/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { t } from '@nextcloud/l10n'

/** The longest folder path the server accepts (SettingsService::MAX_LENGTH), in characters. */
export const MAX_PHOTO_FOLDER_LENGTH = 255

const FORBIDDEN_SEGMENTS = ['', '.', '..']

function isForbiddenCharacter(character: string): boolean {
	return character.charCodeAt(0) < 0x20 || character === '\\'
}

/**
 * Whether `folder` is a path the server accepts as the photo folder (the same rules as its
 * SettingsService): relative to the user's Files, segments separated by "/", none empty, "." or
 * "..", no control characters or backslashes, at most MAX_PHOTO_FOLDER_LENGTH characters.
 */
export function isValidPhotoFolder(folder: string): boolean {
	const characters = [...folder]
	return characters.length > 0
		&& characters.length <= MAX_PHOTO_FOLDER_LENGTH
		&& !characters.some(isForbiddenCharacter)
		&& !folder.split('/').some((segment) => FORBIDDEN_SEGMENTS.includes(segment))
}

/** What to tell the user about `folder`, or null when it is valid. */
export function photoFolderError(folder: string): string | null {
	return isValidPhotoFolder(folder)
		? null
		: t('tripbook', 'Enter a folder path such as Tripbook/Photos: no empty, “.” or “..” parts, at most {max} characters', { max: MAX_PHOTO_FOLDER_LENGTH })
}
