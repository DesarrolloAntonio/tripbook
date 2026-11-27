/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

export interface MapColors {
	planned: string
	visited: string
	home: string
	/** Text and outlines on top of the markers. */
	onMarker: string
}

/**
 * The Nextcloud theme variable behind each color, with a fallback for a theme that lacks it.
 * The `element` variables are the saturated ones that hold against a map; `--color-success` and
 * `--color-warning` are pale tints meant as backgrounds.
 */
const THEME_VARIABLES: Record<keyof MapColors, { variable: string, fallback: string }> = {
	planned: { variable: '--color-primary-element', fallback: '#0082c9' },
	visited: { variable: '--color-element-success', fallback: '#2d7b41' },
	home: { variable: '--color-element-warning', fallback: '#a37200' },
	onMarker: { variable: '--color-primary-element-text', fallback: '#ffffff' },
}

/** Reads the marker colors from the current theme (light, dark, high contrast...). */
export function readMapColors(style: Pick<CSSStyleDeclaration, 'getPropertyValue'>): MapColors {
	const color = (key: keyof MapColors) => {
		const { variable, fallback } = THEME_VARIABLES[key]
		return style.getPropertyValue(variable).trim() || fallback
	}
	return { planned: color('planned'), visited: color('visited'), home: color('home'), onMarker: color('onMarker') }
}
