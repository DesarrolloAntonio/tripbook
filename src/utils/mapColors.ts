/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import categoryStyles from '../../img/category-styles.json'

export interface MapColors {
	planned: string
	visited: string
	home: string
	/** Neutral color for place clusters, distinct from every legend status color. */
	cluster: string
	/** Text and outlines on top of the markers. */
	onMarker: string
	/** The marker color of each key of CATEGORY_COLORS. */
	categories: Record<string, string>
}

/** A color of the Nextcloud theme, with a fallback for a theme that lacks it; or a fixed color. */
interface ThemeColor {
	variable?: string
	fallback: string
	/** Higher-luminance pair for dark Nextcloud themes (≥ 3:1 contrast on #171717 and with dark pin icons). */
	darkFallback?: string
}

type StyleLike = Pick<CSSStyleDeclaration, 'getPropertyValue'> & Partial<Pick<CSSStyleDeclaration, 'colorScheme'>>

/**
 * The Nextcloud theme variable behind each color, with a fallback for a theme that lacks it.
 * Markers are drawn on a busy map, so they use the saturated `--color-element-*` variables, not
 * `--color-success` / `--color-warning`: those are pale tints made for backgrounds and would vanish.
 */
const THEME_VARIABLES: Record<Exclude<keyof MapColors, 'categories'>, ThemeColor> = {
	planned: { variable: '--color-primary-element', fallback: '#0082c9', darkFallback: '#0099e0' },
	visited: { variable: '--color-element-success', fallback: '#2d7b41', darkFallback: '#40a330' },
	home: { variable: '--color-element-warning', fallback: '#a37200', darkFallback: '#ffcc00' },
	cluster: { fallback: '#4b5563' },
	onMarker: { variable: '--color-primary-element-text', fallback: '#ffffff', darkFallback: '#000000' },
}

/** The color keys a category of the user's own can have, in the order the picker shows them. */
export const CATEGORY_COLORS: readonly string[] = categoryStyles.colors

/**
 * The color of each key of CATEGORY_COLORS. Saturated and dark enough to carry the white marker
 * icon in light mode, paired with higher-luminance dark variants for dark themes.
 */
export const CATEGORY_PALETTE: Readonly<Record<string, ThemeColor>> = {
	blue: { variable: '--color-element-info', fallback: '#0071ad', darkFallback: '#0099e0' },
	teal: { fallback: '#00796b', darkFallback: '#26a69a' },
	green: THEME_VARIABLES.visited,
	olive: { fallback: '#5f6b12', darkFallback: '#a3b141' },
	amber: THEME_VARIABLES.home,
	orange: { fallback: '#b54a00', darkFallback: '#f57c20' },
	red: { variable: '--color-element-error', fallback: '#c9302c', darkFallback: '#ff5050' },
	pink: { fallback: '#b0175a', darkFallback: '#ec407a' },
	purple: { fallback: '#7b1fa2', darkFallback: '#ba68c8' },
	brown: { fallback: '#795548', darkFallback: '#a1887f' },
	grey: { fallback: '#5c5c5c', darkFallback: '#9e9e9e' },
	black: { fallback: '#1f1f1f', darkFallback: '#bdbdbd' },
}

function paletteColor(key: string): ThemeColor {
	return CATEGORY_PALETTE[key] ?? CATEGORY_PALETTE[CATEGORY_COLORS[0] ?? ''] ?? THEME_VARIABLES.planned
}

function isDarkStyle(style: StyleLike): boolean {
	const scheme = style.colorScheme?.trim()
	if (scheme === 'dark') {
		return true
	}
	if (scheme === 'light') {
		return false
	}
	if (scheme === 'light dark' || scheme === 'dark light') {
		return typeof window !== 'undefined'
			&& typeof window.matchMedia === 'function'
			&& window.matchMedia('(prefers-color-scheme: dark)').matches
	}
	return false
}

function read(style: StyleLike, { variable, fallback, darkFallback }: ThemeColor, dark: boolean): string {
	return (variable === undefined ? '' : style.getPropertyValue(variable).trim())
		|| (dark && darkFallback !== undefined ? darkFallback : fallback)
}

/** A category color for the page's CSS (adapting to Nextcloud dark theme); an unknown key is the default color. */
export function categoryCssColor(key: string): string {
	const { variable, fallback, darkFallback } = paletteColor(key)
	if (variable !== undefined) {
		return `var(${variable}, ${fallback})`
	}
	return darkFallback === undefined ? fallback : `light-dark(${fallback}, ${darkFallback})`
}

/** Reads the marker colors from the current theme (light, dark, high contrast...) as resolved colors for MapLibre. */
export function readMapColors(style: StyleLike): MapColors {
	const dark = isDarkStyle(style)
	return {
		planned: read(style, THEME_VARIABLES.planned, dark),
		visited: read(style, THEME_VARIABLES.visited, dark),
		home: read(style, THEME_VARIABLES.home, dark),
		cluster: read(style, THEME_VARIABLES.cluster, dark),
		onMarker: read(style, THEME_VARIABLES.onMarker, dark),
		categories: Object.fromEntries(CATEGORY_COLORS.map((key) => [key, read(style, paletteColor(key), dark)])),
	}
}
