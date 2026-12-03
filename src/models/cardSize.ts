/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { t } from '@nextcloud/l10n'

export const CARD_SIZES = ['small', 'medium', 'large'] as const

export type CardSize = typeof CARD_SIZES[number]

export const DEFAULT_CARD_SIZE: CardSize = 'medium'

/** localStorage key of the chosen size: a choice of this screen, so it is kept per browser. */
export const CARD_SIZE_STORAGE_KEY = 'tripbook.cardSize'

/** The narrowest a card gets, in grid baselines; the grid fits as many columns as it can. */
export const CARD_MIN_WIDTH_BASELINES: Readonly<Record<CardSize, number>> = {
	small: 45,
	medium: 60,
	large: 90,
}

export function parseCardSize(value: string | null): CardSize {
	return CARD_SIZES.find((size) => size === value) ?? DEFAULT_CARD_SIZE
}

export function cardSizeLabel(size: CardSize): string {
	return {
		small: t('tripbook', 'Small'),
		medium: t('tripbook', 'Medium'),
		large: t('tripbook', 'Large'),
	}[size]
}
