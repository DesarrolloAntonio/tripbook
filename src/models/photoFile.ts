/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { t } from '@nextcloud/l10n'
import { ApiError } from '../api/http.ts'

/** What the server accepts as the content of a photo (PhotoFiles::EXTENSIONS). */
export const PHOTO_MIME_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/heic']

/** Browsers often leave the type of a HEIC (or other) file empty: the extension tells it then. */
const MIME_TYPE_BY_EXTENSION: Record<string, string> = {
	jpg: 'image/jpeg',
	jpeg: 'image/jpeg',
	png: 'image/png',
	webp: 'image/webp',
	heic: 'image/heic',
}

/** Value for the `accept` attribute of a file input. */
export const PHOTO_ACCEPT = PHOTO_MIME_TYPES.join(',')

const MAX_PHOTO_MEGABYTES = 25

const BYTES_PER_MEGABYTE = 1024 * 1024

const PAYLOAD_TOO_LARGE = 413

const UNSUPPORTED_MEDIA_TYPE = 415

/** The type of `file`: what the browser reports, or else what its extension says (empty when unknown). */
export function mimeTypeOf(file: File): string {
	if (file.type !== '') {
		return file.type
	}
	const extension = file.name.split('.').pop()?.toLowerCase() ?? ''
	return MIME_TYPE_BY_EXTENSION[extension] ?? ''
}

function tooLarge(file: File): string {
	return t('tripbook', '“{name}” is larger than {size} MB', { name: file.name, size: MAX_PHOTO_MEGABYTES })
}

function unsupportedType(file: File): string {
	return t('tripbook', '“{name}” is not a JPEG, PNG, WebP or HEIC image', { name: file.name })
}

/** Why the server would refuse `file`, translated, or undefined when it looks acceptable. */
export function rejectionOf(file: File): string | undefined {
	if (!PHOTO_MIME_TYPES.includes(mimeTypeOf(file))) {
		return unsupportedType(file)
	}
	return file.size > MAX_PHOTO_MEGABYTES * BYTES_PER_MEGABYTE ? tooLarge(file) : undefined
}

/** Tells the user why uploading `file` failed with `error` (translated). */
export function uploadFailureMessage(file: File, error: unknown): string {
	if (error instanceof ApiError && error.status === PAYLOAD_TOO_LARGE) {
		return tooLarge(file)
	}
	if (error instanceof ApiError && error.status === UNSUPPORTED_MEDIA_TYPE) {
		return unsupportedType(file)
	}
	return t('tripbook', 'Could not upload “{name}”', { name: file.name })
}
