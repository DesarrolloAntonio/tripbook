/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'
import { n, t } from '../../../src/l10n.ts'

describe('translations', () => {
	it('keep the signs of a name as they are: they are rendered as text', () => {
		expect(t('tripbook', 'Delete “{name}”? This cannot be undone.', { name: 'Fish & <Chips>' }))
			.toBe('Delete “Fish & <Chips>”? This cannot be undone.')
	})

	it('do so in plurals too', () => {
		expect(n('tripbook', 'Remove “{tag}” from %n place?', 'Remove “{tag}” from %n places?', 2, { tag: 'B&B <3' }))
			.toBe('Remove “B&B <3” from 2 places?')
	})
})
