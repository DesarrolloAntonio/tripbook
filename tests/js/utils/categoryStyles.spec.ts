/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'
import categoryStyles from '../../../img/category-styles.json'
import { categoryColorLabel } from '../../../src/models/categoryStyleLabels.ts'
import { CUSTOM_CATEGORY_ICON_PATHS, customIconImage, customIconPath, isEmojiIcon } from '../../../src/utils/categoryIcons.ts'
import { CATEGORY_PALETTE, categoryCssColor } from '../../../src/utils/mapColors.ts'

// The server accepts exactly the keys of img/category-styles.json (CategoryStyles.php).
describe('the styles of custom categories', () => {
	it('draws every icon key the server accepts, and no other', () => {
		expect(Object.keys(CUSTOM_CATEGORY_ICON_PATHS).sort()).toEqual([...categoryStyles.icons].sort())
	})

	it('has a color for every color key the server accepts, and no other', () => {
		expect(Object.keys(CATEGORY_PALETTE).sort()).toEqual([...categoryStyles.colors].sort())
	})

	it('names every color key', () => {
		expect(categoryStyles.colors.filter((color) => categoryColorLabel(color) === color)).toEqual([])
		expect(categoryColorLabel('black')).toBe('Black')
	})

	it('draws a key of a later version like the default', () => {
		expect(customIconPath('rocket')).toBe(customIconPath('map-marker'))
		expect(customIconImage('rocket')).toBe(customIconImage('map-marker'))
		expect(categoryCssColor('turquoise')).toBe(categoryCssColor('blue'))
	})

	it('names the map images apart from the built-in categories', () => {
		expect(customIconImage('coffee')).toBe('custom-coffee')
	})

	// The same cases as CategoryValidatorTest: both sides must agree on what an emoji icon is.
	it('takes pictographs and flags as emoji icons, not other text', () => {
		for (const emoji of ['🍽️', '🏖', '🇪🇸', '👨‍👩‍👧', '👍🏽']) {
			expect(isEmojiIcon(emoji)).toBe(true)
		}
		for (const text of ['ab', '7', '🍷 wine', '<b>', '🍷'.repeat(11), 'coffee']) {
			expect(isEmojiIcon(text)).toBe(false)
		}
		expect(customIconImage('🍷')).toBe('emoji-🍷')
	})

	it('uses the theme where it has a variable for the color', () => {
		expect(categoryCssColor('red')).toBe('var(--color-element-error, #c9302c)')
		expect(categoryCssColor('teal')).toBe('#00796b')
	})
})
