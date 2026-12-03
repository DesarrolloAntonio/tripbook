/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { t } from '@nextcloud/l10n'

/** What an icon of a custom category shows, for the people who cannot see it (the picker). */
export function categoryIconLabel(icon: string): string {
	const labels: Record<string, string> = {
		'map-marker': t('tripbook', 'Marker'),
		'silverware-fork-knife': t('tripbook', 'Restaurant'),
		food: t('tripbook', 'Food'),
		coffee: t('tripbook', 'Coffee'),
		'glass-wine': t('tripbook', 'Wine'),
		'home-city': t('tripbook', 'Town'),
		tent: t('tripbook', 'Camping'),
		beach: t('tripbook', 'Beach'),
		pool: t('tripbook', 'Swimming pool'),
		spa: t('tripbook', 'Spa'),
		'pine-tree': t('tripbook', 'Forest'),
		waterfall: t('tripbook', 'Waterfall'),
		'image-filter-hdr': t('tripbook', 'Mountain'),
		binoculars: t('tripbook', 'Viewpoint'),
		church: t('tripbook', 'Church'),
		bank: t('tripbook', 'Museum'),
		camera: t('tripbook', 'Photography'),
		ferry: t('tripbook', 'Boat'),
		car: t('tripbook', 'Car'),
		bike: t('tripbook', 'Bike'),
		ski: t('tripbook', 'Skiing'),
		star: t('tripbook', 'Star'),
		heart: t('tripbook', 'Heart'),
		flag: t('tripbook', 'Flag'),
	}
	return labels[icon] ?? icon
}

/** The name of a color of a custom category (the picker). */
export function categoryColorLabel(color: string): string {
	const labels: Record<string, string> = {
		blue: t('tripbook', 'Blue'),
		teal: t('tripbook', 'Teal'),
		green: t('tripbook', 'Green'),
		olive: t('tripbook', 'Olive'),
		amber: t('tripbook', 'Amber'),
		orange: t('tripbook', 'Orange'),
		red: t('tripbook', 'Red'),
		pink: t('tripbook', 'Pink'),
		purple: t('tripbook', 'Purple'),
		brown: t('tripbook', 'Brown'),
		grey: t('tripbook', 'Grey'),
		black: t('tripbook', 'Black'),
	}
	return labels[color] ?? color
}
