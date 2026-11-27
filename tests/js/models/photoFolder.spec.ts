/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'
import { isValidPhotoFolder, MAX_PHOTO_FOLDER_LENGTH, photoFolderError } from '../../../src/models/photoFolder.ts'

describe('isValidPhotoFolder', () => {
	it.each([
		'Tripbook',
		'Tripbook/Photos',
		'Fotos de viaje/Café ☕',
		'a.b/c..d',
		' spaced ',
		'a'.repeat(MAX_PHOTO_FOLDER_LENGTH),
		'🌍'.repeat(MAX_PHOTO_FOLDER_LENGTH),
	])('accepts %j', (folder) => {
		expect(isValidPhotoFolder(folder)).toBe(true)
	})

	it.each([
		['nothing', ''],
		['a parent segment', '../x'],
		['a parent segment in the middle', 'a/../b'],
		['a current-folder segment', './x'],
		['an absolute path', '/Tripbook'],
		['a trailing slash', 'Tripbook/'],
		['an empty segment', 'a//b'],
		['a backslash', 'a\\b'],
		['a control character', 'a\tb'],
		['too many characters', 'a'.repeat(MAX_PHOTO_FOLDER_LENGTH + 1)],
	])('rejects %s', (_reason, folder) => {
		expect(isValidPhotoFolder(folder)).toBe(false)
	})
})

describe('photoFolderError', () => {
	it('is null for a valid folder', () => {
		expect(photoFolderError('Tripbook')).toBeNull()
	})

	it('explains the rule for an invalid one', () => {
		expect(photoFolderError('../x')).toContain('Enter a folder path such as Tripbook/Photos')
	})
})
