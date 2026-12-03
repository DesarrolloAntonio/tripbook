/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import categoryStyles from '../../img/category-styles.json'

export interface MapColors {
	planned: string
	visited: string
	home: string
	/** Text and outlines on top of the markers. */
	onMarker: string
	/** The marker color of each key of CATEGORY_COLORS. */
	categories: Record<string, string>
}

/** A color of the Nextcloud theme, with a fallback for a theme that lacks it; or a fixed color. */
interface ThemeColor {
	variable?: string
	fallback: string
}

/**
 * The Nextcloud theme variable behind each color, with a fallback for a theme that lacks it.
 * Markers are drawn on a busy map, so they use the saturated `--color-element-*` variables, not
 * `--color-success` / `--color-warning`: those are pale tints made for backgrounds and would vanish.
 */
const THEME_VARIABLES: Record<Exclude<keyof MapColors, 'categories'>, ThemeColor> = {
	planned: { variable: '--color-primary-element', fallback: '#0082c9' },
	visited: { variable: '--color-element-success', fallback: '#2d7b41' },
	home: { variable: '--color-element-warning', fallback: '#a37200' },
	onMarker: { variable: '--color-primary-element-text', fallback: '#ffffff' },
}

/** The color keys a category of the user's own can have, in the order the picker shows them. */
export const CATEGORY_COLORS: readonly string[] = categoryStyles.colors

/**
 * The color of each key of CATEGORY_COLORS. Saturated and dark enough to carry the white marker
 * icon; the theme has element variables for four of them, the others have no theme variable.
 */
export const CATEGORY_PALETTE: Readonly<Record<string, ThemeColor>> = {
	blue: { variable: '--color-element-info', fallback: '#0071ad' },
	teal: { fallback: '#00796b' },
	green: THEME_VARIABLES.visited,
	olive: { fallback: '#5f6b12' },
	amber: THEME_VARIABLES.home,
	orange: { fallback: '#b54a00' },
	red: { variable: '--color-element-error', fallback: '#c9302c' },
	pink: { fallback: '#b0175a' },
	purple: { fallback: '#7b1fa2' },
	brown: { fallback: '#795548' },
	grey: { fallback: '#5c5c5c' },
	black: { fallback: '#1f1f1f' },
}

function paletteColor(key: string): ThemeColor {
	return CATEGORY_PALETTE[key] ?? CATEGORY_PALETTE[CATEGORY_COLORS[0] ?? ''] ?? THEME_VARIABLES.planned
}

function read(style: Pick<CSSStyleDeclaration, 'getPropertyValue'>, { variable, fallback }: ThemeColor): string {
	return (variable === undefined ? '' : style.getPropertyValue(variable).trim()) || fallback
}

/** A category color for the page's CSS (the theme variable, falling back); an unknown key is the default color. */
export function categoryCssColor(key: string): string {
	const { variable, fallback } = paletteColor(key)
	return variable === undefined ? fallback : `var(${variable}, ${fallback})`
}

/** Reads the marker colors from the current theme (light, dark, high contrast...). */
export function readMapColors(style: Pick<CSSStyleDeclaration, 'getPropertyValue'>): MapColors {
	return {
		planned: read(style, THEME_VARIABLES.planned),
		visited: read(style, THEME_VARIABLES.visited),
		home: read(style, THEME_VARIABLES.home),
		onMarker: read(style, THEME_VARIABLES.onMarker),
		categories: Object.fromEntries(CATEGORY_COLORS.map((key) => [key, read(style, paletteColor(key))])),
	}
}
