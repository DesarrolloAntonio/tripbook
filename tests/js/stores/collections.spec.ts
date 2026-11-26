/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { deleteCollection, listCollections, updateCollection } from '../../../src/api/collections.ts'
import { ApiError } from '../../../src/api/http.ts'
import { useCollectionsStore } from '../../../src/stores/collections.ts'
import { aCollection } from '../fixtures.ts'

vi.mock('../../../src/api/collections.ts')

async function loadedStore() {
	vi.mocked(listCollections).mockResolvedValue([
		aCollection({ id: 'c1', name: 'Lakes', version: 4 }),
		aCollection({ id: 'c2', name: 'Castles', version: 2 }),
	])
	const collections = useCollectionsStore()
	await collections.load()
	return collections
}

describe('collections store', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		vi.resetAllMocks()
	})

	it('sorts the collections by name', async () => {
		const collections = await loadedStore()

		expect(collections.sorted.map((collection) => collection.name)).toEqual(['Castles', 'Lakes'])
	})

	it('updates based on the loaded version and replaces the collection', async () => {
		vi.mocked(updateCollection).mockResolvedValue(aCollection({ id: 'c1', name: 'Mountain lakes', version: 5 }))
		const collections = await loadedStore()

		await collections.update('c1', { name: 'Mountain lakes' })

		expect(updateCollection).toHaveBeenCalledWith('c1', { name: 'Mountain lakes' }, 4)
		expect(collections.find('c1')).toMatchObject({ name: 'Mountain lakes', version: 5 })
	})

	it('takes the server collection on a conflict so a retry is based on it', async () => {
		const latest = aCollection({ id: 'c1', name: 'Renamed elsewhere', version: 7 })
		vi.mocked(updateCollection).mockRejectedValue(new ApiError(412, undefined, latest))
		const collections = await loadedStore()

		await expect(collections.update('c1', { name: 'Mine' })).rejects.toMatchObject({ status: 412 })

		expect(collections.find('c1')).toEqual(latest)
	})

	it('rejects an unknown collection like the server would', async () => {
		const collections = await loadedStore()

		await expect(collections.update('missing', { name: 'x' })).rejects.toMatchObject({ status: 404 })
		expect(updateCollection).not.toHaveBeenCalled()
	})

	it('forgets a removed collection', async () => {
		vi.mocked(deleteCollection).mockResolvedValue({ id: 'c1', version: 5 })
		const collections = await loadedStore()

		await collections.remove('c1')

		expect(collections.items.map((collection) => collection.id)).toEqual(['c2'])
	})
})
