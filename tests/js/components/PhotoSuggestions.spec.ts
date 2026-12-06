/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { PhotoSuggestion } from '../../../src/api/types.ts'

import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import PhotoSuggestions from '../../../src/components/PhotoSuggestions.vue'

function aSuggestion(overrides: Partial<PhotoSuggestion> = {}): PhotoSuggestion {
	return {
		thumbUrl: 'https://upload.example/thumb.jpg',
		fullUrl: 'https://upload.example/full.jpg',
		pageUrl: 'https://commons.example/File:Full.jpg',
		author: 'Ana',
		license: 'CC BY-SA 4.0',
		licenseUrl: 'https://licenses.example/by-sa/4.0',
		...overrides,
	}
}

function creditOf(suggestion: PhotoSuggestion) {
	return mount(PhotoSuggestions, { props: { suggestions: [suggestion], selected: [] } }).get('.photo-suggestions__credit')
}

describe('PhotoSuggestions', () => {
	it('links the licence of a photo to its text', () => {
		const credit = creditOf(aSuggestion())

		expect(credit.findAll('a').map((link) => [link.text(), link.attributes('href')])).toEqual([
			['Source', 'https://commons.example/File:Full.jpg'],
			['CC BY-SA 4.0', 'https://licenses.example/by-sa/4.0'],
		])
	})

	it('names a licence that has no page without a link to nowhere', () => {
		const credit = creditOf(aSuggestion({ license: 'Public domain', licenseUrl: '' }))

		expect(credit.findAll('a').map((link) => link.text())).toEqual(['Source'])
		expect(credit.text()).toContain('Public domain')
	})
})
