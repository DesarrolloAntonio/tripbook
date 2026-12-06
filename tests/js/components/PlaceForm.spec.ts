/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { VueWrapper } from '@vue/test-utils'
import type { PageConfig } from '../../../src/api/types.ts'

import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import PlaceFormModal from '../../../src/components/PlaceFormModal.vue'
import { geocode } from '../../../src/api/geocode.ts'
import { ApiError } from '../../../src/api/http.ts'
import { createMembership, deleteMembership, listMemberships } from '../../../src/api/memberships.ts'
import { createPhoto, listPhotos, uploadPhotoContent } from '../../../src/api/photos.ts'
import { createPlace, getPlace, listPlaces, updatePlace } from '../../../src/api/places.ts'
import { listTags } from '../../../src/api/tags.ts'
import { GEOCODE_DEBOUNCE_MS } from '../../../src/composables/useGeocodeSearch.ts'
import { RouteName } from '../../../src/routeNames.ts'
import { routes } from '../../../src/router.ts'
import { useCollectionsStore } from '../../../src/stores/collections.ts'
import { useUiStore } from '../../../src/stores/ui.ts'
import { aCollection, aPhoto, aPlace } from '../fixtures.ts'

vi.mock('@nextcloud/dialogs')
vi.mock('../../../src/api/places.ts')
vi.mock('../../../src/api/memberships.ts')
vi.mock('../../../src/api/photos.ts')
vi.mock('../../../src/api/tags.ts')
vi.mock('../../../src/api/geocode.ts')
vi.mock('../../../src/stores/stats.ts', () => ({ useStatsStore: () => ({ reload: vi.fn() }) }))

const CONFIG: PageConfig = {
	mapStyleUrl: 'https://tiles.example/style',
	autofillEnabled: false,
	aiAvailable: false,
	homeSet: false,
	searchAsYouType: true,
	donationUrl: 'https://example.org/donate',
	repositoryUrl: 'https://example.org/repo',
	documentationUrl: 'https://example.org/docs',
	version: '1.2.3',
	photosEnabled: false,
	heicPreviews: true,
}

function provideInitialState(key: string, value: unknown): void {
	const input = document.createElement('input')
	input.type = 'hidden'
	input.id = `initial-state-tripbook-${key}`
	input.value = btoa(JSON.stringify(value))
	document.body.replaceChildren(input)
	// loadState() caches what it read: forget it, so that each test reads its own state.
	Reflect.deleteProperty(window, '_nc_initial_state')
}

/** Mounts the form at `url`: `/place/new` creates, `/place/<id>/edit` edits. */
async function mountForm(url: string) {
	const router = createRouter({ history: createMemoryHistory(), routes })
	await router.push(url)
	useUiStore().followRoute(router.currentRoute.value)
	const id = router.currentRoute.value.params.id
	const wrapper = mount(PlaceFormModal, {
		props: { placeId: typeof id === 'string' ? id : null },
		// The map is covered by the MapCanvas spec; modal and dialogs render in place.
		global: { plugins: [router], stubs: { MapCanvas: true, teleport: true } },
	})
	await flushPromises()
	return { wrapper, router }
}

function selectLabelled(wrapper: VueWrapper, inputLabel: string) {
	const select = wrapper.findAllComponents({ name: 'NcSelect' }).find((candidate) => candidate.props('inputLabel') === inputLabel)
	if (select === undefined) {
		throw new Error(`No select labelled ${inputLabel}`)
	}
	return select
}

async function typeName(wrapper: VueWrapper, name: string): Promise<void> {
	const field = wrapper.findAllComponents({ name: 'NcTextField' }).find((candidate) => candidate.props('label') === 'Name')
	await field?.find('input').setValue(name)
}

async function clickButton(wrapper: VueWrapper, text: string): Promise<void> {
	await wrapper.findAll('button').find((button) => button.text() === text)?.trigger('click')
	await flushPromises()
}

async function submit(wrapper: VueWrapper): Promise<void> {
	await wrapper.find('form').trigger('submit')
	await flushPromises()
}

describe('PlaceForm', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		vi.resetAllMocks()
		provideInitialState('config', CONFIG)
		vi.mocked(listTags).mockResolvedValue([{ tag: 'tower', count: 2 }])
		vi.mocked(listPlaces).mockResolvedValue({ items: [], hiddenNoTravel: 0 })
		vi.mocked(listMemberships).mockResolvedValue([])
		vi.mocked(listPhotos).mockResolvedValue([])
		vi.mocked(getPlace).mockResolvedValue(aPlace({ version: 3 }))
	})

	it('creates a place from a search result and opens it in the sidebar', async () => {
		vi.useFakeTimers()
		vi.mocked(geocode).mockResolvedValue([{ lat: 48.8584, lon: 2.2945, label: 'Eiffel Tower, Paris, France' }])
		vi.mocked(createPlace).mockResolvedValue(aPlace({ id: 'new-place' }))
		const { wrapper, router } = await mountForm('/place/new?category=hotel')

		const search = selectLabelled(wrapper, 'Search for a place or an address')
		search.vm.$emit('search', 'Eiffel')
		vi.advanceTimersByTime(GEOCODE_DEBOUNCE_MS)
		await flushPromises()
		vi.useRealTimers()
		expect(geocode).toHaveBeenCalledWith('Eiffel')
		search.vm.$emit('update:modelValue', { lat: 48.8584, lon: 2.2945, label: 'Eiffel Tower, Paris, France' })
		await flushPromises()
		await submit(wrapper)

		expect(createPlace).toHaveBeenCalledWith(expect.objectContaining({ name: 'Eiffel Tower', latitude: 48.8584, longitude: 2.2945, locationText: 'Paris, France' }))
		expect(router.currentRoute.value.name).toBe(RouteName.Place)
		expect(router.currentRoute.value.params.id).toBe('new-place')
		expect(router.currentRoute.value.query).toEqual({ category: 'hotel' })
	})

	it('searches a public geocoder only on Enter, never while typing', async () => {
		vi.useFakeTimers()
		provideInitialState('config', { ...CONFIG, searchAsYouType: false })
		const { wrapper } = await mountForm('/place/new')
		const search = selectLabelled(wrapper, 'Search for a place or an address')

		search.vm.$emit('search', 'Eiffel')
		vi.advanceTimersByTime(GEOCODE_DEBOUNCE_MS)
		await flushPromises()
		vi.useRealTimers()
		expect(geocode).not.toHaveBeenCalled()
		await search.find('input').trigger('keydown', { key: 'Enter' })

		expect(geocode).toHaveBeenCalledExactlyOnceWith('Eiffel')
		expect(search.props('placeholder')).toBe('Type a place or an address and press Enter')
	})

	it('warns about a similar place and still creates it when asked to', async () => {
		vi.mocked(listPlaces).mockResolvedValue({ items: [{ ...aPlace({ id: 'tower', name: 'Eiffel Tower' }), travel: null }], hiddenNoTravel: 0 })
		vi.mocked(createPlace).mockResolvedValue(aPlace({ id: 'new-place' }))
		const { wrapper } = await mountForm('/place/new')

		await typeName(wrapper, 'Eiffel tower')
		await vi.waitFor(() => expect(wrapper.text()).toContain('This place may already be in your library'))
		expect(wrapper.find('button[type="submit"]').text()).toBe('Create anyway')
		await submit(wrapper)

		expect(createPlace).toHaveBeenCalledWith(expect.objectContaining({ name: 'Eiffel tower' }))
	})

	it('shows the names of similar places as they are written', async () => {
		vi.mocked(listPlaces).mockResolvedValue({ items: [{ ...aPlace({ id: 'tower', name: 'Cafe & <Bar>' }), travel: null }], hiddenNoTravel: 0 })
		const { wrapper } = await mountForm('/place/new')

		await typeName(wrapper, 'Cafe & <Bar>')
		await vi.waitFor(() => expect(wrapper.text()).toContain('Similar places nearby: Cafe & <Bar>'))
	})

	it('starts a new place in the collection it is created from', async () => {
		useCollectionsStore().items = [aCollection({ id: 'c1', name: 'Capitals' })]
		vi.mocked(createPlace).mockResolvedValue(aPlace({ id: 'new-place' }))
		vi.mocked(createMembership).mockResolvedValue({ id: 'm1', version: 1, deleted: false, createdAt: '', updatedAt: '', placeId: 'new-place', collectionId: 'c1' })
		const { wrapper, router } = await mountForm('/collection/c1/place/new')

		await typeName(wrapper, 'Louvre')
		await submit(wrapper)

		expect(createMembership).toHaveBeenCalledWith('new-place', 'c1')
		expect(router.currentRoute.value.name).toBe(RouteName.CollectionPlace)
		expect(router.currentRoute.value.params).toEqual({ collectionId: 'c1', id: 'new-place' })
	})

	it('shows a validation error of the API under its field', async () => {
		vi.mocked(createPlace).mockRejectedValue(new ApiError(400, 'Invalid fields', undefined, { link: 'must be null or an http(s) URL' }))
		const { wrapper } = await mountForm('/place/new')

		await typeName(wrapper, 'Louvre')
		await submit(wrapper)

		const linkField = wrapper.findAllComponents({ name: 'NcTextField' }).find((field) => field.props('label') === 'Website')
		expect(linkField?.text()).toContain('Enter a web address starting with http:// or https://')
	})

	it('uploads the photos added before the first save into the created place', async () => {
		vi.mocked(createPlace).mockResolvedValue(aPlace({ id: 'new-place' }))
		vi.mocked(createPhoto).mockResolvedValue(aPhoto({ id: 'photo-1', placeId: 'new-place' }))
		vi.mocked(uploadPhotoContent).mockResolvedValue(aPhoto({ id: 'photo-1', placeId: 'new-place' }))
		const { wrapper } = await mountForm('/place/new')

		wrapper.getComponent({ name: 'PhotoPicker' }).vm.$emit('pick', [new File(['pixels'], 'tower.png', { type: 'image/png' })])
		await flushPromises()
		expect(wrapper.text()).toContain('tower.png')
		expect(createPhoto).not.toHaveBeenCalled()
		await typeName(wrapper, 'Louvre')
		await submit(wrapper)

		expect(createPhoto).toHaveBeenCalledWith('new-place', { position: 0 })
		expect(uploadPhotoContent).toHaveBeenCalledWith('photo-1', expect.any(File), 'image/png', expect.any(Function))
	})

	it('saves a new place once, even when submitted again while its photos upload', async () => {
		let finishUpload: () => void = () => {}
		vi.mocked(createPlace).mockResolvedValue(aPlace({ id: 'new-place' }))
		vi.mocked(createPhoto).mockResolvedValue(aPhoto({ id: 'photo-1', placeId: 'new-place' }))
		vi.mocked(uploadPhotoContent).mockImplementation(() => new Promise((resolve) => {
			finishUpload = () => resolve(aPhoto({ id: 'photo-1', placeId: 'new-place' }))
		}))
		const { wrapper } = await mountForm('/place/new')
		wrapper.getComponent({ name: 'PhotoPicker' }).vm.$emit('pick', [new File(['pixels'], 'tower.png', { type: 'image/png' })])
		await typeName(wrapper, 'Louvre')

		await submit(wrapper)
		expect(uploadPhotoContent).toHaveBeenCalled()
		expect(wrapper.find('button[type="submit"]').attributes('disabled')).toBeDefined()
		await submit(wrapper)
		finishUpload()
		await flushPromises()

		expect(createPlace).toHaveBeenCalledOnce()
	})

	it('takes typed coordinates and explains invalid ones', async () => {
		vi.mocked(createPlace).mockResolvedValue(aPlace({ id: 'new-place' }))
		const { wrapper } = await mountForm('/place/new')
		const coordinates = wrapper.getComponent({ name: 'CoordinatesField' }).find('input')

		await coordinates.setValue('100, 2')
		await coordinates.trigger('change')
		expect(wrapper.text()).toContain('Enter a latitude from -90 to 90')
		await coordinates.setValue('48.8584, 2.2945')
		await coordinates.trigger('keydown', { key: 'Enter' })
		await typeName(wrapper, 'Louvre')
		await submit(wrapper)

		expect(createPlace).toHaveBeenCalledWith(expect.objectContaining({ latitude: 48.8584, longitude: 2.2945 }))
	})

	it('uploads photos of an existing place at once and bases the save on the version they produced', async () => {
		vi.mocked(createPhoto).mockResolvedValue(aPhoto({ id: 'photo-1' }))
		vi.mocked(uploadPhotoContent).mockResolvedValue(aPhoto({ id: 'photo-1' }))
		vi.mocked(updatePlace).mockResolvedValue(aPlace({ version: 6 }))
		const { wrapper } = await mountForm('/place/place-1/edit')
		await typeName(wrapper, 'Tour Eiffel')
		vi.mocked(getPlace).mockResolvedValue(aPlace({ version: 5 }))

		wrapper.getComponent({ name: 'PhotoPicker' }).vm.$emit('pick', [new File(['pixels'], 'tower.png', { type: 'image/png' })])
		await flushPromises()
		expect(createPhoto).toHaveBeenCalledWith('place-1', { position: 0 })
		expect(wrapper.text()).not.toContain('Uploaded when the place is saved')
		await submit(wrapper)

		expect(updatePlace).toHaveBeenCalledWith('place-1', expect.objectContaining({ name: 'Tour Eiffel' }), 5)
	})

	it('does not offer to change the collections when they could not be loaded', async () => {
		vi.mocked(listMemberships).mockRejectedValue(new ApiError(500))
		vi.mocked(updatePlace).mockResolvedValue(aPlace({ version: 4 }))
		const { wrapper } = await mountForm('/place/place-1/edit')

		expect(selectLabelled(wrapper, 'Collections').props('disabled')).toBe(true)
		await submit(wrapper)

		expect(createMembership).not.toHaveBeenCalled()
		expect(deleteMembership).not.toHaveBeenCalled()
	})

	it('saves the edit based on the version it loaded', async () => {
		vi.mocked(updatePlace).mockResolvedValue(aPlace({ version: 4, name: 'Tour Eiffel' }))
		const { wrapper, router } = await mountForm('/place/place-1/edit')

		await typeName(wrapper, 'Tour Eiffel')
		expect(wrapper.find('button[type="submit"]').text()).toBe('Save')
		await submit(wrapper)

		expect(updatePlace).toHaveBeenCalledWith('place-1', expect.objectContaining({ name: 'Tour Eiffel' }), 3)
		expect(router.currentRoute.value.name).toBe(RouteName.Place)
	})

	it('joins the newly chosen collections and leaves the removed ones after saving', async () => {
		useCollectionsStore().items = [aCollection({ id: 'c1', name: 'Capitals' }), aCollection({ id: 'c2', name: 'Towers' })]
		vi.mocked(listMemberships).mockResolvedValue([{ id: 'm1', version: 1, deleted: false, createdAt: '', updatedAt: '', placeId: 'place-1', collectionId: 'c1' }])
		vi.mocked(updatePlace).mockResolvedValue(aPlace({ version: 4 }))
		vi.mocked(createMembership).mockResolvedValue({ id: 'm2', version: 1, deleted: false, createdAt: '', updatedAt: '', placeId: 'place-1', collectionId: 'c2' })
		vi.mocked(deleteMembership).mockResolvedValue({ id: 'm1', version: 2 })
		const { wrapper } = await mountForm('/place/place-1/edit')

		selectLabelled(wrapper, 'Collections').vm.$emit('update:modelValue', [aCollection({ id: 'c2', name: 'Towers' })])
		await flushPromises()
		await submit(wrapper)

		expect(createMembership).toHaveBeenCalledWith('place-1', 'c2')
		expect(deleteMembership).toHaveBeenCalledWith('m1')
	})

	describe('when leaving with unsaved changes', () => {
		async function leaveAfterTyping() {
			const mounted = await mountForm('/place/new')
			await typeName(mounted.wrapper, 'Half written')
			const leaving = mounted.router.push('/')
			await flushPromises()
			return { ...mounted, leaving }
		}

		it('asks first and stays on the form when told to keep editing', async () => {
			const { wrapper, router, leaving } = await leaveAfterTyping()
			expect(wrapper.text()).toContain('Discard the changes?')

			await clickButton(wrapper, 'Keep editing')
			await leaving

			expect(router.currentRoute.value.name).toBe(RouteName.NewPlace)
			expect(wrapper.text()).not.toContain('Discard the changes?')
		})

		it('leaves once the changes are discarded', async () => {
			const { wrapper, router, leaving } = await leaveAfterTyping()

			await clickButton(wrapper, 'Discard')
			await leaving

			expect(router.currentRoute.value.name).toBe(RouteName.Places)
		})

		it('asks about photos waiting for the place to be saved', async () => {
			const { wrapper, router } = await mountForm('/place/new')
			wrapper.getComponent({ name: 'PhotoPicker' }).vm.$emit('pick', [new File(['pixels'], 'tower.png', { type: 'image/png' })])
			await flushPromises()

			void router.push('/')
			await flushPromises()

			expect(wrapper.text()).toContain('Discard the changes?')
		})

		it('does not ask when nothing was changed', async () => {
			const { wrapper, router } = await mountForm('/place/place-1/edit')

			await router.push('/')

			expect(router.currentRoute.value.name).toBe(RouteName.Places)
			expect(wrapper.text()).not.toContain('Discard the changes?')
		})
	})

	describe('when the place changed elsewhere', () => {
		// Also rated elsewhere, a field this edit does not touch.
		const latest = aPlace({ version: 7, name: 'Renamed elsewhere', rating: 4 })

		async function saveConflicting() {
			vi.mocked(updatePlace).mockRejectedValueOnce(new ApiError(412, undefined, latest))
			const mounted = await mountForm('/place/place-1/edit')
			await typeName(mounted.wrapper, 'My name')
			await submit(mounted.wrapper)
			expect(mounted.wrapper.text()).toContain('This place changed elsewhere')
			return mounted
		}

		it('reloads the server version and drops the local edits', async () => {
			const { wrapper } = await saveConflicting()

			await clickButton(wrapper, 'Reload')

			const name = wrapper.findAllComponents({ name: 'NcTextField' }).find((field) => field.props('label') === 'Name')
			expect(name?.find('input').element.value).toBe('Renamed elsewhere')
			expect(updatePlace).toHaveBeenCalledOnce()
			expect(wrapper.text()).not.toContain('This place changed elsewhere')
		})

		it('overwrites only the changed fields, keeping the other changes made elsewhere', async () => {
			vi.mocked(updatePlace).mockResolvedValue(aPlace({ version: 8, name: 'My name' }))
			const { wrapper, router } = await saveConflicting()

			await clickButton(wrapper, 'Overwrite')

			expect(updatePlace).toHaveBeenLastCalledWith('place-1', expect.objectContaining({ name: 'My name', rating: 4 }), 7)
			expect(router.currentRoute.value.name).toBe(RouteName.Place)
		})
	})
})
