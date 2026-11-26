/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { TagCount } from '../api/types.ts'

import { defineStore } from 'pinia'
import { ref } from 'vue'
import { listTags } from '../api/tags.ts'

/** The tags of the user's places, most used first. */
export const useTagsStore = defineStore('tags', () => {
	const items = ref<TagCount[]>([])

	async function load(): Promise<void> {
		items.value = await listTags()
	}

	return { items, load }
})
