/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'
import { CATEGORY_COLORS, readMapColors } from '../../../src/utils/mapColors.ts'
import { CLUSTER_TEXT_COLOR } from '../../../src/utils/mapLayers.ts'

function themed(variables: Record<string, string>, colorScheme?: string) {
	return { getPropertyValue: (name: string) => variables[name] ?? '', colorScheme }
}

function contrastRatio(hexA: string, hexB: string): number {
	const luminance = (hex: string) => {
		const channels = [hex.slice(1, 3), hex.slice(3, 5), hex.slice(5, 7)]
			.map((part) => Number.parseInt(part, 16) / 255)
			.map((c) => c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4)
		return 0.2126 * channels[0]! + 0.7152 * channels[1]! + 0.0722 * channels[2]!
	}
	const a = luminance(hexA)
	const b = luminance(hexB)
	return (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05)
}

describe('readMapColors', () => {
	it('reads the planned, visited and home colors from the Nextcloud theme', () => {
		const colors = readMapColors(themed({ '--color-primary-element': ' #112233 ', '--color-element-success': '#445566', '--color-element-warning': '#778899' }))

		expect(colors.planned).toBe('#112233')
		expect(colors.visited).toBe('#445566')
		expect(colors.home).toBe('#778899')
	})

	it('falls back for a variable the theme lacks', () => {
		const colors = readMapColors(themed({}))

		expect(colors).toMatchObject({ planned: '#0082c9', visited: '#2d7b41', home: '#a37200', cluster: '#4b5563', onMarker: '#ffffff' })
		expect(colors.categories).toMatchObject({ red: '#c9302c', teal: '#00796b', grey: '#5c5c5c' })
	})

	it('reads the colors of the custom categories, from the theme where it has them', () => {
		const colors = readMapColors(themed({ '--color-element-error': '#ee0000', '--color-element-success': '#445566' }))

		expect(colors.categories).toMatchObject({ red: '#ee0000', green: '#445566', teal: '#00796b' })
	})

	it('resolves dark category colors for MapLibre when color-scheme is dark', () => {
		const colors = readMapColors(themed({
			'--color-element-info': '#0099e0',
			'--color-element-success': '#40a330',
			'--color-element-warning': '#ffcc00',
			'--color-element-error': '#ff5050',
			'--color-primary-element-text': '#000000',
		}, 'dark'))

		expect(colors.categories.grey).toBe('#9e9e9e')
		expect(colors.categories.teal).toBe('#26a69a')
		expect(colors.categories.black).toBe('#bdbdbd')
		for (const value of Object.values(colors.categories)) {
			expect(value).not.toContain('light-dark(')
		}
	})

	it('meets WCAG contrast for cluster labels (>= 4.5:1) and every category pin icon (>= 3:1) in light and dark themes', () => {
		const lightColors = readMapColors(themed({
			'--color-element-info': '#00679e',
			'--color-element-success': '#2d7b41',
			'--color-element-warning': '#a37200',
			'--color-element-error': '#c9302c',
			'--color-primary-element-text': '#ffffff',
		}, 'light'))
		const darkColors = readMapColors(themed({
			'--color-element-info': '#0099e0',
			'--color-element-success': '#40a330',
			'--color-element-warning': '#ffcc00',
			'--color-element-error': '#ff5050',
			'--color-primary-element-text': '#000000',
		}, 'dark'))

		expect(contrastRatio(CLUSTER_TEXT_COLOR, lightColors.cluster)).toBeGreaterThanOrEqual(4.5)
		expect(contrastRatio(CLUSTER_TEXT_COLOR, darkColors.cluster)).toBeGreaterThanOrEqual(4.5)

		for (const key of CATEGORY_COLORS) {
			expect(
				contrastRatio(lightColors.onMarker, lightColors.categories[key]!),
				`light pin icon contrast for ${key}`,
			).toBeGreaterThanOrEqual(3)
			expect(
				contrastRatio(darkColors.onMarker, darkColors.categories[key]!),
				`dark pin icon contrast for ${key}`,
			).toBeGreaterThanOrEqual(3)
		}
	})
})
