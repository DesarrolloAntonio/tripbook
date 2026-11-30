/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/** The shape of a place cover; keep `$cover-aspect` in styles/_cover.scss the same. */
export const COVER_ASPECT = { width: 4, height: 3 }

/** Width of the cover preview on a place card. */
export const CARD_PREVIEW_WIDTH = 400

/** The sidebar is wider than a card: its cover needs a sharper picture. */
export const HERO_PREVIEW_WIDTH = 800

/** The banner over the grid spans the whole content area. */
export const BANNER_PREVIEW_WIDTH = 1600

export interface PreviewSize {
	width: number
	height: number
}

/** The size of a cover preview `width` wide, in the cover's aspect ratio. */
export function coverPreviewSize(width: number): PreviewSize {
	return { width, height: Math.round(width * COVER_ASPECT.height / COVER_ASPECT.width) }
}
