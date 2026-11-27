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

	async function load(): Promise<void> {
		items.value = await listTags()
	}

	/** Refreshes the tags after a write; a failure is reported, not thrown, as the write itself succeeded. */
	async function reload(): Promise<void> {
		try {
			await load()
		} catch (error) {
			reportError(t('tripbook', 'Could not load the tags'), error)
		}
	}

	return { items, load, reload }
})
