/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { CardSize } from '../models/cardSize.ts'

import { ref } from 'vue'
import { logger } from '../logger.ts'
import { CARD_SIZE_STORAGE_KEY, parseCardSize } from '../models/cardSize.ts'

/** Storage can be unavailable (blocked, private mode): the size then lasts until the page is left. */
function readSavedSize(): CardSize {
	try {
		return parseCardSize(localStorage.getItem(CARD_SIZE_STORAGE_KEY))
	} catch (error) {
		logger.warn('Could not read the card size', { error })
		return parseCardSize(null)
	}
}

// One for the page: the menu that sets it and the grid that reads it share it.
const size = ref<CardSize>(readSavedSize())

/** The size of the place cards, kept in localStorage for the next visit. */
export function useCardSize() {
	function setSize(value: CardSize): void {
		size.value = value
		try {
			localStorage.setItem(CARD_SIZE_STORAGE_KEY, value)
		} catch (error) {
			logger.warn('Could not save the card size', { error })
		}
	}

	return { size, setSize }
}
