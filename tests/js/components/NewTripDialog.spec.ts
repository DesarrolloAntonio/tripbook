/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { PageConfig } from '../../../src/api/types.ts'

import { showInfo, showSuccess } from '@nextcloud/dialogs'
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import NewTripDialog from '../../../src/components/NewTripDialog.vue'
import { albumFileIds, listAlbums } from '../../../src/api/albums.ts'
import { getImmichStatus, listImmichAlbums } from '../../../src/api/immich.ts'
import { createTrip, importPhotos, listTrips, MAX_IMPORT_FILES } from '../../../src/api/trips.ts'
import { routes } from '../../../src/router.ts'
import { pickFolder } from '../../../src/utils/pickFolder.ts'
import { aTrip } from '../fixtures.ts'

const config = vi.hoisted(() => ({ photosEnabled: true, immichConfigured: false }))

vi.mock('@nextcloud/initial-state', () => ({ loadState: () => config satisfies Partial<PageConfig> }))
vi.mock('@nextcloud/dialogs')
vi.mock('../../../src/api/albums.ts')
vi.mock('../../../src/api/immich.ts')
vi.mock('../../../src/api/trips.ts', async (importOriginal) => ({
	...await importOriginal<object>(),
	createTrip: vi.fn(),
	importPhotos: vi.fn(),
	listTrips: vi.fn(),
}))
vi.mock('../../../src/utils/pickFolder.ts')

async function mountDialog() {
	const router = createRouter({ history: createMemoryHistory(), routes })
	await router.push('/')
	const wrapper = mount(NewTripDialog, { props: { open: true }, global: { plugins: [router] }, attachTo: document.body })
	await flushPromises()
	return { wrapper, router }
}

/** The dialog is teleported out of the component, so it is looked up in the page. */
function buttonNamed(name: string): HTMLButtonElement {
	const button = [...document.querySelectorAll('button')].find((candidate) => candidate.textContent?.trim() === name)
	if (button === undefined) {
		throw new Error(`No button named ${name}`)
	}
	return button
}

function radioLabelled(label: string): HTMLInputElement | undefined {
	return [...document.querySelectorAll<HTMLInputElement>('input[type="radio"]')]
		.find((radio) => radio.closest('.checkbox-radio-switch')?.textContent?.includes(label))
}

async function typeName(name: string): Promise<void> {
	const input = document.querySelector<HTMLInputElement>('input[type="text"]')!
	input.value = name
	input.dispatchEvent(new Event('input'))
	await flushPromises()
}

async function chooseRadio(label: string): Promise<void> {
	const radio = radioLabelled(label)!
	radio.checked = true
	radio.dispatchEvent(new Event('change'))
	await flushPromises()
}

describe('NewTripDialog', () => {
	beforeEach(() => {
		document.body.replaceChildren()
		setActivePinia(createPinia())
		vi.resetAllMocks()
		config.photosEnabled = true
		vi.mocked(listAlbums).mockResolvedValue([{ name: 'Iceland', count: 2 }])
		vi.mocked(listTrips).mockResolvedValue([])
		vi.mocked(createTrip).mockResolvedValue(aTrip({ id: 'trip-9' }))
		vi.mocked(importPhotos).mockResolvedValue({ added: 2, restored: 0, skipped: 1, trip: aTrip({ id: 'trip-9' }) })
	})

	it('offers the albums only when the Photos app is enabled', async () => {
		config.photosEnabled = false

		await mountDialog()

		expect(radioLabelled('Album')).toBeUndefined()
		expect(listAlbums).not.toHaveBeenCalled()
	})

	it('names each album with its number of photos', async () => {
		const { wrapper } = await mountDialog()

		expect(wrapper.findComponent({ name: 'NcSelect' }).props('options')).toEqual([{ name: 'Iceland', count: 2, label: 'Iceland (2 photos)' }])
	})

	it('cannot create a trip without a name or without photos', async () => {
		await mountDialog()

		expect(buttonNamed('Create trip').disabled).toBe(true)
		await typeName('Iceland')
		expect(buttonNamed('Create trip').disabled).toBe(true)
	})

	it('tells before creating anything that an album is too large', async () => {
		const { wrapper } = await mountDialog()
		await typeName('Everything')
		await wrapper.findComponent({ name: 'NcSelect' }).vm.$emit('update:modelValue', { name: 'Everything', count: MAX_IMPORT_FILES + 1 })
		await flushPromises()

		expect(document.body.textContent).toContain(`A trip takes at most ${MAX_IMPORT_FILES} photos`)
		expect(buttonNamed('Create trip').disabled).toBe(true)
	})

	it('creates the trip from the files of the chosen album and opens it', async () => {
		vi.mocked(albumFileIds).mockResolvedValue([101, 102, 103])
		const { wrapper, router } = await mountDialog()
		await typeName('Iceland 2026')
		await wrapper.findComponent({ name: 'NcSelect' }).vm.$emit('update:modelValue', { name: 'Iceland', count: 2 })
		await flushPromises()

		buttonNamed('Create trip').click()
		await flushPromises()

		expect(albumFileIds).toHaveBeenCalledWith('Iceland')
		expect(createTrip).toHaveBeenCalledWith({ name: 'Iceland 2026' })
		expect(importPhotos).toHaveBeenCalledWith('trip-9', { fileIds: [101, 102, 103], album: 'Iceland' })
		// The trip view is loaded lazily: under load that takes longer than the default second.
		await vi.waitFor(() => expect(router.currentRoute.value.path).toBe('/trip/trip-9'), { timeout: 10_000 })
		expect(showSuccess).toHaveBeenCalledWith('Added 2 photos')
		expect(showInfo).toHaveBeenCalledWith('1 file skipped (not an image or not readable)')
	})

	it('creates the trip from the images of a folder', async () => {
		vi.mocked(pickFolder).mockResolvedValue({ id: 77, path: '/Photos/Iceland' })
		await mountDialog()
		await typeName('Iceland')
		await chooseRadio('Folder')

		buttonNamed('Choose folder').click()
		await flushPromises()
		expect(document.body.textContent).toContain('/Photos/Iceland')
		buttonNamed('Create trip').click()
		await flushPromises()

		expect(importPhotos).toHaveBeenCalledWith('trip-9', { folderId: 77 })
	})

	it('auto-fills the trip name from the chosen album without overwriting a manual name', async () => {
		vi.mocked(listAlbums).mockResolvedValue([
			{ name: 'Seville', count: 12 },
			{ name: 'Granada', count: 8 },
		])
		const { wrapper } = await mountDialog()
		const input = document.querySelector<HTMLInputElement>('input[type="text"]')!

		await wrapper.findComponent({ name: 'NcSelect' }).vm.$emit('update:modelValue', { name: 'Seville', count: 12 })
		await flushPromises()
		expect(input.value).toBe('Seville')
		expect(buttonNamed('Create trip').disabled).toBe(false)

		// Switching albums before typing updates the suggested name.
		await wrapper.findComponent({ name: 'NcSelect' }).vm.$emit('update:modelValue', { name: 'Granada', count: 8 })
		await flushPromises()
		expect(input.value).toBe('Granada')

		// Once edited manually, picking another album leaves the typed name intact.
		await typeName('Andalusia 2026')
		await wrapper.findComponent({ name: 'NcSelect' }).vm.$emit('update:modelValue', { name: 'Seville', count: 12 })
		await flushPromises()
		expect(input.value).toBe('Andalusia 2026')
	})

	it('auto-fills the trip name from the chosen folder name without overwriting a manual name', async () => {
		vi.mocked(pickFolder).mockResolvedValueOnce({ id: 77, path: '/Photos/Seville/' })
			.mockResolvedValueOnce({ id: 78, path: '/Photos/Cordoba' })
			.mockResolvedValueOnce({ id: 79, path: '/' })
		await mountDialog()
		const input = document.querySelector<HTMLInputElement>('input[type="text"]')!
		await chooseRadio('Folder')

		buttonNamed('Choose folder').click()
		await flushPromises()
		expect(input.value).toBe('Seville')

		buttonNamed('Choose folder').click()
		await flushPromises()
		expect(input.value).toBe('Cordoba')

		// Root folder has no name segment: keep the existing name.
		buttonNamed('Choose folder').click()
		await flushPromises()
		expect(input.value).toBe('Cordoba')

		await typeName('Spring break')
		vi.mocked(pickFolder).mockResolvedValueOnce({ id: 80, path: '/Photos/Cadiz' })
		buttonNamed('Choose folder').click()
		await flushPromises()
		expect(input.value).toBe('Spring break')
	})

	it('creates a trip without photos to build by hand from places', async () => {
		const { router } = await mountDialog()
		await typeName('Summer Plan')
		await chooseRadio('Empty itinerary (add stops and places next)')

		expect(buttonNamed('Create trip').disabled).toBe(false)
		buttonNamed('Create trip').click()
		await flushPromises()

		expect(createTrip).toHaveBeenCalledWith({ name: 'Summer Plan' })
		expect(importPhotos).not.toHaveBeenCalled()
		await vi.waitFor(() => expect(router.currentRoute.value.path).toBe('/trip/trip-9'), { timeout: 10_000 })
	})

	it('creates a trip from an Immich album and from an Immich date range when connected', async () => {
		config.immichConfigured = true
		vi.mocked(getImmichStatus).mockResolvedValue({ configured: true, connected: true, publicUrl: null, serverVersion: '3.4.2' })
		vi.mocked(listImmichAlbums).mockResolvedValue([
			{ id: 'imm-alb-1', name: 'Japan 2026', assetCount: 42, startDate: '2026-04-01', endDate: '2026-04-12', thumbnailAssetId: null },
		])
		try {
			const { wrapper } = await mountDialog()
			await chooseRadio('Immich album')
			await wrapper.findComponent({ name: 'NcSelect' }).vm.$emit('update:modelValue', { id: 'imm-alb-1', name: 'Japan 2026', assetCount: 42, startDate: '2026-04-01', endDate: '2026-04-12', thumbnailAssetId: null })
			await flushPromises()

			const input = document.querySelector<HTMLInputElement>('input[type="text"]')!
			expect(input.value).toBe('Japan 2026')
			buttonNamed('Create trip').click()
			await flushPromises()

			expect(importPhotos).toHaveBeenCalledWith('trip-9', { immichAlbumId: 'imm-alb-1' })
		} finally {
			config.immichConfigured = false
		}
	})

	it('shows an activity indicator and importing label while importing photos', async () => {
		let finishImport!: (value: { added: number, restored: number, skipped: number, trip: ReturnType<typeof aTrip> }) => void
		vi.mocked(importPhotos).mockImplementationOnce(() => new Promise((resolve) => {
			finishImport = resolve
		}))
		vi.mocked(listAlbums).mockResolvedValue([{ name: 'Lisbon', count: 5 }])

		const { wrapper } = await mountDialog()
		await wrapper.findComponent({ name: 'NcSelect' }).vm.$emit('update:modelValue', { name: 'Lisbon', count: 5 })
		await flushPromises()

		buttonNamed('Create trip').click()
		await flushPromises()

		expect(document.querySelector('[role="status"]')?.textContent).toContain('Importing photos…')
		expect(buttonNamed('Importing photos…').disabled).toBe(true)
		expect(buttonNamed('Cancel').disabled).toBe(true)

		finishImport({ added: 5, restored: 0, skipped: 0, trip: aTrip({ id: 'trip-9' }) })
		await flushPromises()
	})
})
