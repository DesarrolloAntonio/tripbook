/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { TagCount } from '../api/types.ts'

import { t } from '@nextcloud/l10n'
import { defineStore } from 'pinia'
import { ref } from 'vue'
import { listTags } from '../api/tags.ts'
import { reportError } from '../reportError.ts'

/** The tags of the user's places, most used first. */
export const useTagsStore = defineStore('tags', () => {
	const items = ref<TagCount[]>([])

	/** (Re)loads the tags; a failure is reported, not thrown: they only offer choices, and after a write the write itself succeeded. */
	async function reload(): Promise<void> {
		try {
			items.value = await listTags()
		} catch (error) {
			reportError(t('tripbook', 'Could not load the tags'), error)
		}
	}

	return { items, reload }
})
