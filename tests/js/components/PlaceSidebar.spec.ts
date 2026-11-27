/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { PageConfig, Place } from '../../../src/api/types.ts'

import { showInfo, showSuccess } from '@nextcloud/dialogs'
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import PlaceSidebar from '../../../src/components/PlaceSidebar.vue'
import { ApiError } from '../../../src/api/http.ts'
import { deleteMembership, listMemberships } from '../../../src/api/memberships.ts'
import { listPhotos } from '../../../src/api/photos.ts'
import { deletePlace, getPlace, listPlaces, updatePlace } from '../../../src/api/places.ts'
import { RouteName } from '../../../src/routeNames.ts'
import { routes } from '../../../src/router.ts'
import { useCollectionsStore } from '../../../src/stores/collections.ts'
import { usePlacesStore } from '../../../src/stores/places.ts'
import { useUiStore } from '../../../src/stores/ui.ts'
import { aCollection, aPhoto, aPlace, aSummary } from '../fixtures.ts'

vi.mock('@nextcloud/dialogs')
vi.mock('../../../src/api/places.ts')
vi.mock('../../../src/api/memberships.ts')
vi.mock('../../../src/api/photos.ts')
vi.mock('../../../src/stores/stats.ts', () => ({ useStatsStore: () => ({ reload: vi.fn() }) }))

const CONFIG: PageConfig = {
	mapStyleUrl: 'https://tiles.example/style',
	autofillEnabled: false,
	aiAvailable: false,
	homeSet: false,
	donationUrl: 'https://example.org/donate',
	repositoryUrl: 'https://example.org/repo',
	documentationUrl: 'https://example.org/docs',
	version: '1.2.3',
}

/** Renders the page config the way the server does, for `loadState`. */
function provideInitialState(key: string, value: unknown): void {
	const input = document.createElement('input')
	input.type = 'hidden'
	input.id = `initial-state-tripbook-${key}`
	input.value = btoa(JSON.stringify(value))
	document.body.replaceChildren(input)
}

/** Mounts the sidebar of `place`; `load` is what the server answers when it is fetched. */
async function mountSidebar(
	place = aPlace(),
	url = '/place/place-1?category=hotel',
	load: () => Promise<Place> = () => Promise.resolve(place),
) {
	vi.mocked(getPlace).mockImplementation(load)
	const router = createRouter({ history: createMemoryHistory(), routes })
	await router.push(url)
	const wrapper = mount(PlaceSidebar, {
		props: { placeId: place.id },
		// The map itself is covered by the MapCanvas spec; the dialog is rendered in place.
		global: { plugins: [router], stubs: { MapCanvas: true, teleport: true } },
	})
	await flushPromises()
	return { wrapper, router }
}

describe('PlaceSidebar', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		vi.resetAllMocks()
		provideInitialState('config', CONFIG)
		vi.mocked(listMemberships).mockResolvedValue([])
		vi.mocked(listPhotos).mockResolvedValue([])
	})

	it('shows the place name and its category', async () => {
		const { wrapper } = await mountSidebar(aPlace({ name: 'Eiffel Tower', category: 'hotel' }))

		expect(wrapper.text()).toContain('Eiffel Tower')
		expect(wrapper.text()).toContain('Hotel')
		expect(wrapper.text()).not.toContain('Hotels')
	})

	it('shows the name as the heading of the hero and the category over the cover', async () => {
		const { wrapper } = await mountSidebar(aPlace({ name: 'Eiffel Tower', category: 'hotel', coverPhotoId: 'photo-1' }))

		const hero = wrapper.find('.place-hero')
		expect(hero.find('h2').text()).toBe('Eiffel Tower')
		expect(hero.text()).toContain('Hotel')
		expect(hero.find('img').exists()).toBe(true)
	})

	it('shows the facts of the place: location, rating and status', async () => {
		const { wrapper } = await mountSidebar(aPlace({ locationText: 'Paris, France' }))

		expect(wrapper.find('.place-facts').text()).toContain('Paris, France')
		expect(wrapper.find('.place-facts').find('button[aria-label="4 stars"]').exists()).toBe(true)
		expect(wrapper.find('.place-facts').text()).toContain('Visited')
	})

	it('offers the website as a button that opens in a new tab, only when the place has one', async () => {
		const { wrapper } = await mountSidebar(aPlace({ link: 'https://tower.example' }))
		const website = wrapper.find('.place-buttons a')

		expect(website.text()).toBe('Website')
		expect(website.attributes('href')).toBe('https://tower.example')
		expect(website.attributes('target')).toBe('_blank')
		expect(website.attributes('rel')).toBe('noopener noreferrer')

		const { wrapper: without } = await mountSidebar(aPlace({ link: null }))
		expect(without.find('.place-buttons').text()).not.toContain('Website')
	})

	it('shows the place on the map, centered on it and keeping the filters', async () => {
		const { wrapper, router } = await mountSidebar(aPlace({ latitude: 48.8584, longitude: 2.2945 }))

		await wrapper.findAll('.place-buttons button').find((button) => button.text() === 'Show on map')?.trigger('click')
		// The map view is a lazy route: the navigation ends once it is loaded.
		await vi.waitFor(() => expect(router.currentRoute.value.name).toBe(RouteName.MapPlace))

		expect(router.currentRoute.value.params.id).toBe('place-1')
		expect(router.currentRoute.value.query).toMatchObject({ category: 'hotel', lat: '48.85840', lon: '2.29450' })
	})

	it('cannot show a place without coordinates on the map', async () => {
		const { wrapper } = await mountSidebar(aPlace({ latitude: null, longitude: null }))

		expect(wrapper.find('.place-buttons').text()).not.toContain('Show on map')
	})

	it('renders the description as Markdown', async () => {
		const { wrapper } = await mountSidebar(aPlace({ description: 'A **very** tall tower' }))

		expect(wrapper.find('strong').text()).toBe('very')
	})

	it('opens the link and the source in a new tab without leaking the opener', async () => {
		const { wrapper } = await mountSidebar(aPlace({ link: 'https://tower.example', sourceUrl: 'https://video.example/1' }))

		const anchors = wrapper.findAll('a[target="_blank"]')

		expect(anchors.map((anchor) => anchor.attributes('href'))).toEqual(['https://tower.example', 'https://video.example/1'])
		for (const anchor of anchors) {
			expect(anchor.attributes('rel')).toContain('noopener')
			expect(anchor.attributes('rel')).toContain('noreferrer')
		}
	})

	it('saves the status with the version it shows and updates the listed card', async () => {
		vi.mocked(listPlaces).mockResolvedValue({ items: [aSummary({ version: 3 })], hiddenNoTravel: 0 })
		vi.mocked(updatePlace).mockResolvedValue(aPlace({ version: 4, status: 'visited' }))
		const places = usePlacesStore()
		await places.loadPage(true)
		const { wrapper } = await mountSidebar(aPlace({ version: 3 }))

		await wrapper.find('input[type="checkbox"]').setValue(true)
		await flushPromises()

		expect(updatePlace).toHaveBeenCalledWith('place-1', { status: 'visited' }, 3)
		expect(places.items[0]?.status).toBe('visited')
	})

	it('saves the rating that was clicked', async () => {
		vi.mocked(updatePlace).mockResolvedValue(aPlace({ version: 2, rating: 4 }))
		const { wrapper } = await mountSidebar()

		await wrapper.find('button[aria-label="4 stars"]').trigger('click')

		expect(updatePlace).toHaveBeenCalledWith('place-1', { rating: 4 }, 1)
	})

	it('bases a quick second save on the version the first one produced', async () => {
		vi.mocked(updatePlace)
			.mockResolvedValueOnce(aPlace({ version: 2, rating: 3 }))
			.mockResolvedValueOnce(aPlace({ version: 3, rating: 4 }))
		const { wrapper } = await mountSidebar()

		await wrapper.find('button[aria-label="3 stars"]').trigger('click')
		await wrapper.find('button[aria-label="4 stars"]').trigger('click')
		await flushPromises()

		expect(updatePlace).toHaveBeenNthCalledWith(1, 'place-1', { rating: 3 }, 1)
		expect(updatePlace).toHaveBeenNthCalledWith(2, 'place-1', { rating: 4 }, 2)
		expect(showInfo).not.toHaveBeenCalled()
	})

	it('goes back to the view when the place does not exist', async () => {
		const { router } = await mountSidebar(aPlace(), '/place/gone?category=hotel', () => Promise.reject(new ApiError(404, 'Not found')))

		expect(showInfo).toHaveBeenCalledWith('This place does not exist anymore')
		expect(router.currentRoute.value.name).toBe(RouteName.Places)
		expect(router.currentRoute.value.query).toEqual({ category: 'hotel' })
	})

	it('shows the latest version and says so when the place changed elsewhere', async () => {
		const latest = aPlace({ version: 7, name: 'Renamed elsewhere' })
		vi.mocked(updatePlace).mockRejectedValue(new ApiError(412, undefined, latest))
		const { wrapper } = await mountSidebar()

		await wrapper.find('input[type="checkbox"]').setValue(true)
		await flushPromises()

		expect(showInfo).toHaveBeenCalledWith('Updated elsewhere, showing the latest version')
		expect(wrapper.text()).toContain('Renamed elsewhere')
	})

	it('asks before deleting, then deletes and returns to the grid with its filters', async () => {
		vi.mocked(deletePlace).mockResolvedValue({ id: 'place-1', version: 2 })
		const { wrapper, router } = await mountSidebar()

		await wrapper.find('button[aria-label="Actions"]').trigger('click')
		await flushPromises()
		// The actions menu is a popover rendered into the body.
		const menuItems = Array.from(document.body.querySelectorAll<HTMLElement>('[role="menuitem"]'))
		menuItems.find((item) => item.textContent?.trim() === 'Delete')?.click()
		await flushPromises()
		expect(deletePlace).not.toHaveBeenCalled()
		expect(wrapper.text()).toContain('This cannot be undone')

		const confirm = wrapper.findAll('button').find((button) => button.text() === 'Delete' && button.attributes('role') !== 'menuitem')
		await confirm?.trigger('click')
		await flushPromises()

		expect(deletePlace).toHaveBeenCalledWith('place-1')
		expect(showSuccess).toHaveBeenCalledWith('Place deleted')
		expect(router.currentRoute.value.name).toBe(RouteName.Places)
		expect(router.currentRoute.value.query).toEqual({ category: 'hotel' })
	})

	it('opens the edit form of the place over the same view, keeping the filters', async () => {
		const { wrapper, router } = await mountSidebar()

		await wrapper.find('button[aria-label="Actions"]').trigger('click')
		await flushPromises()
		const menuItems = Array.from(document.body.querySelectorAll<HTMLElement>('[role="menuitem"]'))
		menuItems.find((item) => item.textContent?.trim() === 'Edit')?.click()
		await flushPromises()

		expect(router.currentRoute.value.name).toBe(RouteName.EditPlace)
		expect(router.currentRoute.value.params.id).toBe('place-1')
		expect(router.currentRoute.value.query).toEqual({ category: 'hotel' })
	})

	it('sets the cover to the chosen photo, based on the place version it shows', async () => {
		vi.mocked(listPhotos).mockResolvedValue([aPhoto({ id: 'photo-1' }), aPhoto({ id: 'photo-2', position: 1 })])
		vi.mocked(updatePlace).mockResolvedValue(aPlace({ version: 2, coverPhotoId: 'photo-2' }))
		const { wrapper } = await mountSidebar(aPlace({ version: 1 }))
		wrapper.getComponent({ name: 'NcAppSidebar' }).vm.$emit('update:active', 'photos')
		await flushPromises()

		await wrapper.getComponent({ name: 'PhotosTab' }).vm.$emit('setCover', 'photo-2')
		await flushPromises()

		expect(updatePlace).toHaveBeenCalledWith('place-1', { coverPhotoId: 'photo-2' }, 1)
	})

	it('closes back to the map when it was opened over the map', async () => {
		const { wrapper, router } = await mountSidebar(aPlace(), '/map/place/place-1?lat=40&lon=-3&z=6')
		useUiStore().followRoute(router.currentRoute.value)

		wrapper.getComponent({ name: 'NcAppSidebar' }).vm.$emit('close')
		await flushPromises()

		expect(router.currentRoute.value.name).toBe(RouteName.Map)
		expect(router.currentRoute.value.query).toEqual({ lat: '40', lon: '-3', z: '6' })
	})

	it('lists the collections of the place and removes it from one through its chip', async () => {
		const capitals = aCollection({ id: 'c1', name: 'Capitals' })
		useCollectionsStore().items = [capitals]
		vi.mocked(listMemberships).mockResolvedValue([{ id: 'm1', version: 1, deleted: false, createdAt: '', updatedAt: '', placeId: 'place-1', collectionId: 'c1' }])
		vi.mocked(deleteMembership).mockResolvedValue({ id: 'm1', version: 2 })
		const { wrapper } = await mountSidebar()

		expect(wrapper.find('.collection-chips__list').text()).toBe('Capitals')
		await wrapper.find('button[aria-label="Remove from Capitals"]').trigger('click')
		await flushPromises()

		expect(deleteMembership).toHaveBeenCalledWith('m1')
		expect(wrapper.find('.collection-chips__list').exists()).toBe(false)
	})
})
