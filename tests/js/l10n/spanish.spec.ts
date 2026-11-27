/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'
// @ts-expect-error The script is plain JavaScript without type declarations.
import { extractSourceKeys, readTranslations, untranslatedKeys } from '../../../scripts/extract-l10n.mjs'

const PLACEHOLDER = /\{\w+\}|%n/g

function placeholders(text: string): string[] {
	return (text.match(PLACEHOLDER) ?? []).sort()
}

/** The English singular of a key, which has all the placeholders of the plural too. */
function singularOf(key: string): string {
	return key.startsWith('_') ? key.slice(1, key.indexOf('_::_')) : key
}

describe('Spanish translation', () => {
	it('has an entry for every string of the source (run scripts/extract-l10n.mjs to list the missing ones)', () => {
		expect(untranslatedKeys()).toEqual([])
	})

	it('has no entry for a string the source no longer uses', () => {
		const used = new Set<string>(extractSourceKeys())

		expect(Object.keys(readTranslations()).filter((key) => !used.has(key))).toEqual([])
	})

	it('keeps the placeholders of every string', () => {
		const translations: Record<string, string | string[]> = readTranslations()

		for (const [source, translation] of Object.entries(translations)) {
			for (const form of [translation].flat()) {
				expect(placeholders(form), source).toEqual(placeholders(singularOf(source)))
			}
		}
	})
})
