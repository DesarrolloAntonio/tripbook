/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'
import { CARD_PREVIEW_WIDTH, coverPreviewSize, HERO_PREVIEW_WIDTH } from '../../../src/utils/coverPreview.ts'

describe('coverPreviewSize', () => {
	it('keeps the cover aspect ratio', () => {
		expect(coverPreviewSize(CARD_PREVIEW_WIDTH)).toEqual({ width: 400, height: 300 })
		expect(coverPreviewSize(HERO_PREVIEW_WIDTH)).toEqual({ width: 800, height: 600 })
	})

	it('rounds to whole pixels', () => {
		expect(coverPreviewSize(100)).toEqual({ width: 100, height: 75 })
		expect(coverPreviewSize(101).height).toBe(76)
	})
})
