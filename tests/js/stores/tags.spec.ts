/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { showError } from '@nextcloud/dialogs'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { listTags } from '../../../src/api/tags.ts'
import { useTagsStore } from '../../../src/stores/tags.ts'

vi.mock('@nextcloud/dialogs')
vi.mock('../../../src/api/tags.ts')

describe('tags store', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		vi.resetAllMocks()
	})

	it('loads the tags with their counts', async () => {
		vi.mocked(listTags).mockResolvedValue([{ tag: 'beach', count: 4 }])
		const tags = useTagsStore()

		await tags.reload()

		expect(tags.items).toEqual([{ tag: 'beach', count: 4 }])
	})

	it('reports a failure instead of throwing it', async () => {
		vi.mocked(listTags).mockRejectedValue(new Error('offline'))

		await expect(useTagsStore().reload()).resolves.toBeUndefined()

		expect(showError).toHaveBeenCalledWith('Could not load the tags')
	})
})
