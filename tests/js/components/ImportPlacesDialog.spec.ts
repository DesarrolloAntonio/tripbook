/*!
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { showError, showSuccess, showWarning } from '@nextcloud/dialogs'
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import ImportPlacesDialog from '../../../src/components/ImportPlacesDialog.vue'
import { ApiError } from '../../../src/api/http.ts'
import { importPlaces, previewPlaceImport } from '../../../src/api/places.ts'
import { useCategoriesStore } from '../../../src/stores/categories.ts'
import { useCollectionsStore } from '../../../src/stores/collections.ts'

vi.mock('@nextcloud/dialogs')
vi.mock('../../../src/api/places.ts')

function buttonContaining(label: string): HTMLButtonElement | undefined {
	return [...document.querySelectorAll('button')].find((b) => b.textContent?.includes(label))
}

/** jsdom has no `File.arrayBuffer()`. */
function withBytes(file: File, text: string): void {
	Object.defineProperty(file, 'arrayBuffer', { value: () => Promise.resolve(new TextEncoder().encode(text).buffer) })
}

describe('ImportPlacesDialog', () => {
	beforeEach(() => {
		vi.resetAllMocks()
		setActivePinia(createPinia())
		document.body.replaceChildren(Object.assign(document.createElement('div'), { id: 'content-vue' }))
		useCategoriesStore().items = []
		useCollectionsStore().items = [
			{
				id: 'col-1',
				version: 1,
				deleted: false,
				createdAt: '2026-08-01T00:00:00Z',
				updatedAt: '2026-08-01T00:00:00Z',
				name: 'Summer',
				description: null,
			},
		]
	})

	it('previews a chosen file, skips duplicates by default, and imports selected places', async () => {
		vi.mocked(previewPlaceImport).mockResolvedValue({
			format: 'geojson',
			total: 2,
			duplicateCount: 1,
			skippedInvalid: 0,
			skippedFiles: [],
			places: [
				{
					name: 'Prado Museum',
					description: null,
					latitude: 40.4138,
					longitude: -3.6921,
					locationText: 'Madrid',
					category: null,
					status: null,
					rating: null,
					link: null,
					tags: [],
					duplicate: true,
					duplicateOf: 'Prado Museum',
				},
				{
					name: 'Retiro Park',
					description: 'Green oasis',
					latitude: 40.4153,
					longitude: -3.6838,
					locationText: null,
					category: null,
					status: null,
					rating: null,
					link: null,
					tags: ['park'],
					duplicate: false,
					duplicateOf: null,
				},
			],
		})
		vi.mocked(importPlaces).mockResolvedValue({ created: 1, skipped: 0, collectionFailed: 0, placeIds: ['p-new'] })

		const wrapper = mount(ImportPlacesDialog, {
			props: { open: true, defaultCollectionId: 'col-1' },
			attachTo: '#content-vue',
		})
		await flushPromises()

		const file = new File(['{"type":"FeatureCollection","features":[]}'], 'Saved Places.json', { type: 'application/json' })
		withBytes(file, '{"type":"FeatureCollection","features":[]}')
		const input = document.querySelector<HTMLInputElement>('input[type="file"]')!
		Object.defineProperty(input, 'files', { value: [file], configurable: true })
		input.dispatchEvent(new Event('change'))
		await flushPromises()

		expect(previewPlaceImport).toHaveBeenCalledWith('{"type":"FeatureCollection","features":[]}', 'Saved Places.json')
		expect(document.body.textContent).toContain('GeoJSON')
		expect(document.body.textContent).toContain('1 of 2 selected')
		expect(document.body.textContent).toContain('Already exists')

		// Select all -> 2 of 2 selected, then Skip duplicates -> back to 1 of 2.
		buttonContaining('Select all')?.click()
		await flushPromises()
		expect(document.body.textContent).toContain('2 of 2 selected')

		buttonContaining('Skip duplicates')?.click()
		await flushPromises()
		expect(document.body.textContent).toContain('1 of 2 selected')

		buttonContaining('Import 1 place')?.click()
		await flushPromises()

		expect(importPlaces).toHaveBeenCalledWith({
			places: [
				{
					name: 'Retiro Park',
					description: 'Green oasis',
					latitude: 40.4153,
					longitude: -3.6838,
					locationText: null,
					category: null,
					status: null,
					rating: null,
					link: null,
					tags: ['park'],
				},
			],
			status: 'planned',
			category: 'general',
			collectionId: 'col-1',
			tags: [],
		})
		expect(showSuccess).toHaveBeenCalledTimes(1)
		expect(wrapper.emitted('imported')).toEqual([[1]])
		wrapper.unmount()
	})

	it('warns when imported places could not be linked to the chosen collection', async () => {
		vi.mocked(previewPlaceImport).mockResolvedValue({
			format: 'csv',
			total: 1,
			duplicateCount: 0,
			skippedInvalid: 0,
			skippedFiles: [],
			places: [
				{
					name: 'Retiro Park',
					description: null,
					latitude: 40.4153,
					longitude: -3.6838,
					locationText: null,
					category: null,
					status: null,
					rating: null,
					link: null,
					tags: [],
					duplicate: false,
					duplicateOf: null,
				},
			],
		})
		vi.mocked(importPlaces).mockResolvedValue({ created: 1, skipped: 0, collectionFailed: 1, placeIds: ['p-new'] })

		const wrapper = mount(ImportPlacesDialog, {
			props: { open: true, defaultCollectionId: 'col-1' },
			attachTo: '#content-vue',
		})
		await flushPromises()

		const file = new File(['Name\nRetiro Park\n'], 'places.csv', { type: 'text/csv' })
		withBytes(file, 'Name\nRetiro Park\n')
		const input = document.querySelector<HTMLInputElement>('input[type="file"]')!
		Object.defineProperty(input, 'files', { value: [file], configurable: true })
		input.dispatchEvent(new Event('change'))
		await flushPromises()

		buttonContaining('Import 1 place')?.click()
		await flushPromises()

		expect(showWarning).toHaveBeenCalledTimes(1)
		expect(showSuccess).not.toHaveBeenCalled()
		wrapper.unmount()
	})

	it('sends .zip archives base64-encoded and shows the Google Takeout badge', async () => {
		vi.mocked(previewPlaceImport).mockResolvedValue({
			format: 'takeout',
			total: 1,
			duplicateCount: 0,
			skippedInvalid: 0,
			skippedFiles: ['Quiero ir.csv'],
			places: [
				{
					name: 'Prado Museum',
					description: 'Free entry',
					latitude: 40.4138,
					longitude: -3.6921,
					locationText: 'Madrid',
					category: null,
					status: 'planned',
					rating: null,
					link: null,
					tags: ['Want to go'],
					duplicate: false,
					duplicateOf: null,
				},
			],
		})

		const wrapper = mount(ImportPlacesDialog, {
			props: { open: true },
			attachTo: '#content-vue',
		})
		await flushPromises()

		const rawBytes = new Uint8Array([80, 75, 3, 4])
		const file = new File([rawBytes], 'takeout-2026.zip', { type: 'application/zip' })
		Object.defineProperty(file, 'arrayBuffer', { value: () => Promise.resolve(rawBytes.buffer) })
		const input = document.querySelector<HTMLInputElement>('input[type="file"]')!
		Object.defineProperty(input, 'files', { value: [file], configurable: true })
		input.dispatchEvent(new Event('change'))
		await flushPromises()

		expect(previewPlaceImport).toHaveBeenCalledWith('UEsDBA==', 'takeout-2026.zip', 'base64')
		expect(document.body.textContent).toContain('Google Takeout')
		expect(document.body.textContent).toContain('Could not read 1 file of the archive: Quiero ir.csv')
		wrapper.unmount()
	})

	/** Opens the dialog and chooses a file. */
	async function choose(name: string) {
		const wrapper = mount(ImportPlacesDialog, { props: { open: true }, attachTo: '#content-vue' })
		await flushPromises()
		const file = new File(['x'], name)
		Object.defineProperty(file, 'text', { value: () => Promise.resolve('x') })
		Object.defineProperty(file, 'arrayBuffer', { value: () => Promise.resolve(new Uint8Array([120]).buffer) })
		const input = document.querySelector<HTMLInputElement>('input[type="file"]')!
		Object.defineProperty(input, 'files', { value: [file], configurable: true })
		input.dispatchEvent(new Event('change'))
		await flushPromises()
		return wrapper
	}

	it('says why a file was refused, once', async () => {
		vi.mocked(previewPlaceImport).mockRejectedValue(new ApiError(400, undefined, undefined, { content: 'At most 500 places per import' }))
		const wrapper = await choose('places.csv')
		expect(document.body.textContent).toContain('This file has more than 500 places.')
		expect(document.body.textContent).not.toContain('Check that it is a valid')
		expect(showError).not.toHaveBeenCalled()

		vi.mocked(previewPlaceImport).mockRejectedValue(new ApiError(400, undefined, undefined, { content: 'No saved places found in this archive' }))
		wrapper.unmount()
		const emptyArchive = await choose('takeout.zip')
		expect(document.body.textContent).toContain('No saved places were found in this archive.')
		expect(document.body.textContent).toContain('Maps (your places)')
		expect(document.body.textContent).not.toContain('Check that it is a valid')
		emptyArchive.unmount()

		vi.mocked(previewPlaceImport).mockRejectedValue(new ApiError(400, undefined, undefined, { content: 'Not a valid KML or GPX file' }))
		const other = await choose('places.kml')
		expect(document.body.textContent).toContain('Check that it is a valid')
		other.unmount()
	})

	it('tells which places have no coordinates and labels every selector', async () => {
		const place = { description: null, locationText: null, category: null, status: null, rating: null, link: null, tags: [], duplicate: false, duplicateOf: null }
		vi.mocked(previewPlaceImport).mockResolvedValue({
			format: 'csv',
			total: 2,
			duplicateCount: 0,
			skippedInvalid: 0,
			skippedFiles: [],
			places: [{ ...place, name: 'Ramen', latitude: null, longitude: null }, { ...place, name: 'Prado', latitude: 40.4, longitude: -3.6 }],
		} as Awaited<ReturnType<typeof previewPlaceImport>>)
		const wrapper = await choose('Want to go.csv')
		expect(document.body.textContent).toContain('1 place has no coordinates')
		const rows = [...document.querySelectorAll('.import-places__item')].map((row) => row.textContent?.includes('No coordinates'))
		expect(rows).toEqual([true, false])
		for (const label of ['Default status', 'Default category', 'Add to collection']) {
			expect(document.body.textContent).toContain(label)
		}
		wrapper.unmount()
	})
})
