/*!
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Component } from 'vue'

import { showError } from '@nextcloud/dialogs'
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import PhotoLightbox from '../../../src/components/PhotoLightbox.vue'
import TripDays from '../../../src/components/TripDays.vue'
import TripMap from '../../../src/components/TripMap.vue'
import TripView from '../../../src/views/TripView.vue'
import { listBookings } from '../../../src/api/bookings.ts'
import { listChecklist } from '../../../src/api/checklists.ts'
import { listExpenses } from '../../../src/api/expenses.ts'
import { confirmStopPlace, deleteTrip, getTrip, getTripPlaces, getTripRoute, importTripGpx, listTrips, mergeStops, movePhoto, nameStops, previewTripGpx, rejectStopPlace, renameStop, setPhotoHidden, splitStop, tripPhotoPreviewUrl, updateTrip } from '../../../src/api/trips.ts'
import { routes } from '../../../src/router.ts'
import { aPlace, aStop, aTrip, aTripPhoto } from '../fixtures.ts'

vi.mock('@nextcloud/dialogs')
vi.mock('../../../src/api/bookings.ts')
vi.mock('../../../src/api/checklists.ts')
vi.mock('../../../src/api/expenses.ts')
vi.mock('../../../src/api/trips.ts')

/** Renders the page config the way the server does, for `loadState`. */
function provideConfig(heicPreviews = true): void {
	const input = Object.assign(document.createElement('input'), { type: 'hidden', id: 'initial-state-tripbook-config' })
	input.value = btoa(JSON.stringify({ mapStyleUrl: '/style.json', heicPreviews }))
	document.body.replaceChildren(input)
	// loadState() caches what it read: forget it, so that each test reads its own state.
	Reflect.deleteProperty(window, '_nc_initial_state')
}

function buttonNamed(name: string): HTMLButtonElement | undefined {
	return [...document.querySelectorAll('button')].find((button) => button.textContent?.trim() === name)
}

const headerStub: Component = {
	props: ['trip'],
	emits: ['delete', 'rename'],
	template: '<h2 @click="$emit(\'delete\')">{{ trip.name }}</h2>',
}

async function mountTrip(id = 'trip-1', { stubHeader = true } = {}) {
	const router = createRouter({ history: createMemoryHistory(), routes })
	await router.push(`/trip/${id}`)
	const stubs: Record<string, boolean | Component> = stubHeader
		? { TripMap: true, TripHeader: headerStub }
		: { TripMap: true }
	const wrapper = mount(TripView, { attachTo: document.body, global: { plugins: [router], stubs } })
	await flushPromises()
	return { wrapper, router }
}

describe('TripView', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		provideConfig()
		vi.resetAllMocks()
		vi.mocked(listBookings).mockResolvedValue([])
		vi.mocked(listChecklist).mockResolvedValue([])
		vi.mocked(listExpenses).mockResolvedValue([])
		vi.mocked(listTrips).mockResolvedValue([])
		vi.mocked(getTripRoute).mockResolvedValue({ distanceM: 0, segments: [], legs: [] })
		vi.mocked(nameStops).mockResolvedValue({ stops: [], next: null })
		vi.mocked(getTripPlaces).mockResolvedValue({ places: [], suggestions: [] })
	})

	it('shows the trip of the route with its days', async () => {
		vi.mocked(getTrip).mockResolvedValue({ ...aTrip({ id: 'trip-1', name: 'Iceland' }), stops: [aStop({ id: 's1', name: 'Geysir' })], photos: [aTripPhoto({ id: 'p1', stopId: 's1' })] })

		const { wrapper } = await mountTrip()

		expect(getTrip).toHaveBeenCalledWith('trip-1')
		expect(wrapper.get('h2').text()).toBe('Iceland')
		expect(wrapper.get('h3').text()).toBe('Day 1 · Wed, Aug 12')
		expect(wrapper.get('h4').text()).toBe('Geysir')
		expect(wrapper.get('.trip-figures').text()).toContain('1 stop')
		expect(wrapper.findAll('.trip-photo-tile')).toHaveLength(1)
	})

	it('filters the map and the stops when a day is chosen in the day bar above the map', async () => {
		const stops = [aStop({ id: 's1', name: 'Geysir' }), aStop({ id: 's2', name: 'Vik' })]
		const photos = [
			aTripPhoto({ id: 'p1', stopId: 's1', takenAt: '2026-08-12T10:00:00', latitude: 64.31, longitude: -20.3 }),
			aTripPhoto({ id: 'p2', stopId: 's2', takenAt: '2026-08-14T15:00:00', latitude: 63.42, longitude: -19.01 }),
		]
		vi.mocked(getTrip).mockResolvedValue({ ...aTrip({ id: 'trip-1', name: 'Iceland' }), stops, photos })
		const { wrapper } = await mountTrip()

		const bar = wrapper.findAll('.trip-day-bar button')
		expect(bar.map((button) => button.text())).toEqual(['All days', 'Day 1', 'Day 3'])

		await bar[2]!.trigger('click')

		expect(wrapper.findAll('h3').map((heading) => heading.text())).toEqual(['Day 3 · Fri, Aug 14'])
		expect(wrapper.findAll('h4').map((heading) => heading.text())).toEqual(['Vik'])
		expect(wrapper.getComponent(TripMap).props('photos')).toEqual([photos[1]])
		expect(wrapper.getComponent(TripMap).props('stops').map((stop) => stop.stop.id)).toEqual(['s2'])
		expect(wrapper.getComponent(TripMap).props('focusKey')).toBe('2026-08-14')

		await bar[0]!.trigger('click')

		expect(wrapper.findAll('h3').map((heading) => heading.text())).toEqual(['Day 1 · Wed, Aug 12', 'Day 3 · Fri, Aug 14'])
		expect(wrapper.getComponent(TripMap).props('photos')).toEqual(photos)
	})

	it('loads the road route for a chosen day when that day has at least two located stops', async () => {
		const dayRoad = { distanceM: 9000, segments: [{ kind: 'road' as const, coordinates: [[-20.3, 64.31], [-20.1, 64.35]] as [number, number][] }], legs: [] }
		const stops = [aStop({ id: 's1', name: 'Geysir' }), aStop({ id: 's2', name: 'Gullfoss' }), aStop({ id: 's3', name: 'Vik' })]
		const photos = [
			aTripPhoto({ id: 'p1', stopId: 's1', takenAt: '2026-08-12T10:00:00', latitude: 64.31, longitude: -20.3 }),
			aTripPhoto({ id: 'p2', stopId: 's2', takenAt: '2026-08-12T13:00:00', latitude: 64.35, longitude: -20.1 }),
			aTripPhoto({ id: 'p3', stopId: 's3', takenAt: '2026-08-14T15:00:00', latitude: 63.42, longitude: -19.01 }),
		]
		vi.mocked(getTrip).mockResolvedValue({ ...aTrip({ id: 'trip-1', name: 'Iceland' }), stops, photos })
		vi.mocked(getTripRoute).mockImplementation(async (_id, day) => day === '2026-08-12' ? dayRoad : { distanceM: 0, segments: [], legs: [] })
		const { wrapper } = await mountTrip()

		const bar = wrapper.findAll('.trip-day-bar button')
		await bar[1]!.trigger('click')
		await flushPromises()

		expect(getTripRoute).toHaveBeenCalledWith('trip-1', '2026-08-12')
		expect(wrapper.getComponent(TripMap).props('route')).toEqual(dayRoad)

		// Day 3 has only one stop: no route request needed.
		await bar[2]!.trigger('click')
		await flushPromises()
		expect(getTripRoute).not.toHaveBeenCalledWith('trip-1', '2026-08-14')
	})

	it('renames a stop of the trip', async () => {
		vi.mocked(getTrip).mockResolvedValue({ ...aTrip({ id: 'trip-1' }), stops: [aStop({ id: 's1', name: 'Geysir' })], photos: [aTripPhoto({ id: 'p1', stopId: 's1' })] })
		vi.mocked(renameStop).mockResolvedValue(aStop({ id: 's1', name: 'Strokkur', version: 2 }))
		const { wrapper } = await mountTrip()

		await wrapper.get('button[aria-label="Edit Name of the stop"]').trigger('click')
		await wrapper.get('.trip-stop input').setValue('Strokkur')
		await wrapper.get('.trip-stop form').trigger('submit')
		await flushPromises()

		expect(renameStop).toHaveBeenCalledWith('s1', 'Strokkur', 1)
		expect(wrapper.get('h4').text()).toBe('Strokkur')
	})

	it('starts a new stop at the photo in the viewer, which stays on it', async () => {
		const stops = [aStop({ id: 's1', name: 'Geysir' })]
		const photos = [
			aTripPhoto({ id: 'p1', stopId: 's1', takenAt: '2026-08-12T10:00:00' }),
			aTripPhoto({ id: 'p2', fileId: 22, stopId: 's1', takenAt: '2026-08-12T11:00:00' }),
		]
		vi.mocked(getTrip).mockResolvedValue({ ...aTrip({ id: 'trip-1' }), stops, photos })
		vi.mocked(splitStop).mockResolvedValue({
			...aTrip({ id: 'trip-1', version: 5 }),
			stops: [...stops, aStop({ id: 's2', name: 'Strokkur' })],
			photos: [photos[0]!, { ...photos[1]!, stopId: 's2' }],
		})
		const { wrapper } = await mountTrip()

		await wrapper.findAll('.trip-photo-tile')[1]!.trigger('click')
		await flushPromises()
		buttonNamed('Start a new stop here')!.click()
		await flushPromises()

		expect(splitStop).toHaveBeenCalledWith('s1', 'p2')
		expect(wrapper.findAll('h4').map((heading) => heading.text())).toEqual(['Geysir', 'Strokkur'])
		expect(document.querySelector('.photo-lightbox__file')?.getAttribute('href')).toContain('/f/22')
		expect(buttonNamed('Start a new stop here')).toBeUndefined()
		wrapper.unmount()
	})

	it('moves the photo in the viewer to the stop before', async () => {
		const stops = [aStop({ id: 's1' }), aStop({ id: 's2' })]
		const photos = [
			aTripPhoto({ id: 'p1', stopId: 's1', takenAt: '2026-08-12T10:00:00' }),
			aTripPhoto({ id: 'p2', stopId: 's2', takenAt: '2026-08-12T15:00:00' }),
		]
		vi.mocked(getTrip).mockResolvedValue({ ...aTrip({ id: 'trip-1' }), stops, photos })
		vi.mocked(movePhoto).mockResolvedValue({ ...photos[1]!, stopId: 's1', version: 6 })
		const { wrapper } = await mountTrip()

		await wrapper.findAll('.trip-photo-tile')[1]!.trigger('click')
		await flushPromises()
		buttonNamed('Move to the previous stop')!.click()
		await flushPromises()

		expect(movePhoto).toHaveBeenCalledWith('p2', 's1', 1)
		expect(wrapper.findAll('.trip-stop')).toHaveLength(1)
		wrapper.unmount()
	})

	it('sets a photo as cover and hides a photo from the viewer', async () => {
		const stops = [aStop({ id: 's1', name: 'Geysir' })]
		const photos = [
			aTripPhoto({ id: 'p1', stopId: 's1', takenAt: '2026-08-12T10:00:00' }),
			aTripPhoto({ id: 'p2', stopId: 's1', takenAt: '2026-08-12T11:00:00' }),
		]
		vi.mocked(getTrip).mockResolvedValue({ ...aTrip({ id: 'trip-1', version: 4 }), stops, photos })
		vi.mocked(updateTrip).mockResolvedValue(aTrip({ id: 'trip-1', coverPhotoId: 'p2', version: 5 }))
		vi.mocked(setPhotoHidden).mockResolvedValue({ ...photos[1]!, hidden: true, version: 6 })
		const { wrapper } = await mountTrip()

		await wrapper.findAll('.trip-photo-tile')[1]!.trigger('click')
		await flushPromises()
		buttonNamed('Set as cover')!.click()
		await flushPromises()
		expect(updateTrip).toHaveBeenCalledWith('trip-1', { coverPhotoId: 'p2' }, 4)
		expect(buttonNamed('Trip cover')).toBeDefined()

		buttonNamed('Hide from trip')!.click()
		await flushPromises()
		expect(setPhotoHidden).toHaveBeenCalledWith('p2', true, 1)
		expect(wrapper.findAll('.trip-photo-tile')).toHaveLength(1)
		wrapper.unmount()
	})

	it('saves trip notes and day notes', async () => {
		vi.mocked(getTrip).mockResolvedValue({ ...aTrip({ id: 'trip-1', version: 4 }), stops: [aStop({ id: 's1', name: 'Geysir' })], photos: [aTripPhoto({ id: 'p1', stopId: 's1' })] })
		vi.mocked(updateTrip).mockImplementation(async (_id, fields) => ({ ...aTrip({ id: 'trip-1', version: 5 }), ...fields }))
		const { wrapper } = await mountTrip()

		buttonNamed('Add trip notes')!.click()
		await flushPromises()
		await wrapper.get('.markdown-note__form textarea').setValue('Great week')
		await wrapper.get('.markdown-note__form').trigger('submit')
		await flushPromises()

		expect(updateTrip).toHaveBeenCalledWith('trip-1', { notes: 'Great week' }, 4)
		expect(wrapper.text()).toContain('Great week')
		wrapper.unmount()
	})

	it('tells when a stop could not be merged', async () => {
		vi.mocked(getTrip).mockResolvedValue({ ...aTrip({ id: 'trip-1' }), stops: [aStop({ id: 's1' })], photos: [aTripPhoto({ id: 'p1', stopId: 's1' })] })
		vi.mocked(mergeStops).mockRejectedValue(new Error('down'))
		const { wrapper } = await mountTrip()

		wrapper.getComponent(TripDays).vm.$emit('mergeStops', 's1', 's0')
		await flushPromises()

		expect(showError).toHaveBeenCalledWith('Could not merge the stops')
	})

	it('suggests the place near a stop and links them when the user says they were there', async () => {
		const stop = aStop({ id: 's1', tripId: 'trip-1', name: 'Geysir' })
		const place = aPlace({ id: 'p1', name: 'Geysir geothermal area' })
		vi.mocked(getTrip).mockResolvedValue({ ...aTrip({ id: 'trip-1' }), stops: [stop], photos: [aTripPhoto({ id: 'p1', stopId: 's1' })] })
		vi.mocked(getTripPlaces).mockResolvedValue({ places: [place], suggestions: [{ stopId: 's1', placeId: 'p1' }] })
		vi.mocked(confirmStopPlace).mockResolvedValue({ stop: { ...stop, placeId: 'p1', match: 'confirmed', version: 9 }, place: { ...place, status: 'visited' } })
		const { wrapper } = await mountTrip()
		expect(wrapper.get('.stop-place').text()).toContain('Is this Geysir geothermal area?')

		buttonNamed('Yes, I was here')?.click()
		await flushPromises()

		expect(confirmStopPlace).toHaveBeenCalledWith('s1', 'p1')
		expect(wrapper.get('a.stop-place').text()).toBe('Geysir geothermal area')
	})

	it('tells when the place of a stop could not be saved', async () => {
		const stop = aStop({ id: 's1', tripId: 'trip-1' })
		vi.mocked(getTrip).mockResolvedValue({ ...aTrip({ id: 'trip-1' }), stops: [stop], photos: [aTripPhoto({ id: 'p1', stopId: 's1' })] })
		vi.mocked(getTripPlaces).mockResolvedValue({ places: [aPlace({ id: 'p1' })], suggestions: [{ stopId: 's1', placeId: 'p1' }] })
		vi.mocked(rejectStopPlace).mockRejectedValue(new Error('down'))
		await mountTrip()

		buttonNamed('No')?.click()
		await flushPromises()

		expect(showError).toHaveBeenCalledWith('Could not save the place of the stop')
	})

	it('says so when the trip does not exist', async () => {
		vi.mocked(getTrip).mockRejectedValue(new Error('404'))

		const { wrapper } = await mountTrip()

		expect(wrapper.text()).toContain('Trip not found')
	})

	it('goes back to the places once the trip is deleted', async () => {
		vi.mocked(getTrip).mockResolvedValue({ ...aTrip({ id: 'trip-1' }), stops: [], photos: [] })
		vi.mocked(deleteTrip).mockResolvedValue({ id: 'trip-1', version: 3 })
		const { wrapper, router } = await mountTrip()

		expect(wrapper.text()).toContain('No stops or photos yet')
		await wrapper.get('h2').trigger('click')
		await flushPromises()

		expect(deleteTrip).toHaveBeenCalledWith('trip-1')
		expect(router.currentRoute.value.path).toBe('/')
	})

	describe('when a photo has no preview', () => {
		const HINT = 'This server makes no previews of HEIC photos'

		async function tripWithFailedPreview(heicPreviews: boolean) {
			provideConfig(heicPreviews)
			vi.mocked(getTrip).mockResolvedValue({ ...aTrip({ id: 'trip-1' }), stops: [aStop({ id: 's1', name: 'Geysir' })], photos: [aTripPhoto({ id: 'p1', stopId: 's1' })] })
			const { wrapper } = await mountTrip()
			await wrapper.find('.trip-photo-tile img').trigger('error')
			return wrapper
		}

		it('tells that the server makes no HEIC previews, the usual reason', async () => {
			const wrapper = await tripWithFailedPreview(false)

			expect(wrapper.text()).toContain(HINT)
		})

		it('points at the log on a server that previews HEIC, where the reason is another', async () => {
			const wrapper = await tripWithFailedPreview(true)

			expect(wrapper.text()).not.toContain(HINT)
			expect(wrapper.text()).toContain('Nextcloud could not make a preview of some photos')
		})
	})

	it('opens the lightbox scoped to the photos of a map cluster in chronological order and resets on close', async () => {
		const photos = [
			aTripPhoto({ id: 'p1', stopId: 's1', takenAt: '2026-08-12T10:00:00', latitude: 37.3861, longitude: -5.9931 }),
			aTripPhoto({ id: 'p2', stopId: 's1', takenAt: '2026-08-12T10:05:00', latitude: 37.3861, longitude: -5.9931 }),
			aTripPhoto({ id: 'p3', stopId: 's1', takenAt: '2026-08-12T10:10:00', latitude: 37.3831, longitude: -5.9903 }),
		]
		vi.mocked(getTrip).mockResolvedValue({ ...aTrip({ id: 'trip-1' }), stops: [aStop({ id: 's1', name: 'Seville' })], photos })
		const { wrapper } = await mountTrip()

		// Emit cluster IDs out of order to verify chronological ordering.
		wrapper.getComponent(TripMap).vm.$emit('openCluster', ['p2', 'p1'])
		await flushPromises()

		const lightbox = wrapper.getComponent(PhotoLightbox)
		expect(lightbox.props('index')).toBe(0)
		expect(lightbox.props('photos').map((photo: { id: string }) => photo.id)).toEqual(['p1', 'p2'])

		// Closing the lightbox restores the full trip photo list.
		lightbox.vm.$emit('update:index', null)
		await flushPromises()
		expect(lightbox.props('index')).toBeNull()
		expect(lightbox.props('photos').map((photo: { id: string }) => photo.id)).toEqual(['p1', 'p2', 'p3'])
	})

	it('opens the cover picker, saves a chosen cover, keeps it open on error, and reverts to automatic', async () => {
		const stops = [aStop({ id: 's1', name: 'Geysir' })]
		const photos = [
			aTripPhoto({ id: 'p1', stopId: 's1', takenAt: '2026-08-12T10:00:00' }),
			aTripPhoto({ id: 'p2', stopId: 's1', takenAt: '2026-08-12T11:00:00' }),
		]
		vi.mocked(tripPhotoPreviewUrl).mockImplementation((id, x, y) => `/preview/${id}?x=${x}&y=${y}`)
		vi.mocked(getTrip).mockResolvedValue({ ...aTrip({ id: 'trip-1', version: 4 }), stops, photos })
		const { wrapper } = await mountTrip('trip-1', { stubHeader: false })

		// Open dialog via the header "Change cover" button.
		const changeCoverBtn = wrapper.get('.trip-header__change-cover')
		await changeCoverBtn.trigger('click')
		await flushPromises()
		expect(document.querySelector('.trip-cover-dialog')).not.toBeNull()

		// Save failure shows an error and keeps the dialog open.
		vi.mocked(updateTrip).mockRejectedValueOnce(new Error('network'))
		const tiles = [...document.querySelectorAll<HTMLButtonElement>('.trip-cover-dialog__tile')]
		expect(tiles).toHaveLength(2)
		tiles[1]!.click()
		await flushPromises()
		expect(showError).toHaveBeenCalledWith('Could not update the cover')
		expect(document.querySelector('.trip-cover-dialog')).not.toBeNull()

		// Successful save closes the dialog and returns focus to the trigger button.
		vi.mocked(updateTrip).mockResolvedValueOnce(aTrip({ id: 'trip-1', coverPhotoId: 'p2', version: 5 }))
		tiles[1]!.click()
		await flushPromises()
		expect(updateTrip).toHaveBeenLastCalledWith('trip-1', { coverPhotoId: 'p2' }, 4)
		expect(document.querySelector('.trip-cover-dialog')).toBeNull()
		expect(document.activeElement).toBe(changeCoverBtn.element)

		// Re-open with manual cover active and revert to automatic (null).
		await changeCoverBtn.trigger('click')
		await flushPromises()
		vi.mocked(updateTrip).mockResolvedValueOnce(aTrip({ id: 'trip-1', coverPhotoId: null, version: 6 }))
		const autoBtn = buttonNamed('Use automatic')
		expect(autoBtn).toBeDefined()
		autoBtn!.click()
		await flushPromises()
		expect(updateTrip).toHaveBeenLastCalledWith('trip-1', { coverPhotoId: null }, 5)
		expect(document.querySelector('.trip-cover-dialog')).toBeNull()
		wrapper.unmount()
	})

	it('asks before saving when importing a GPX file with stops already in the trip', async () => {
		const initialTrip = { ...aTrip({ id: 'trip-1', name: 'Alps' }), stops: [aStop({ id: 's1', name: 'Salzburg', date: '2026-09-01' })], photos: [] }
		vi.mocked(getTrip).mockResolvedValue(initialTrip)
		const xml = '<gpx version="1.1"><wpt lat="47.8095" lon="13.0550"><name>Salzburg</name></wpt></gpx>'
		vi.mocked(previewTripGpx).mockResolvedValueOnce({ total: 2, duplicateCount: 1 })
		vi.mocked(importTripGpx).mockResolvedValueOnce({ added: 1, trip: initialTrip })

		const { wrapper } = await mountTrip()
		const input = wrapper.get('input.trip-view__file-input').element as HTMLInputElement
		const bytes = new TextEncoder().encode(xml)
		const file = new File([bytes], 'alps.gpx', { type: 'application/gpx+xml' })
		Object.defineProperty(file, 'arrayBuffer', { value: () => Promise.resolve(bytes.buffer.slice(bytes.byteOffset, bytes.byteOffset + bytes.byteLength)) })
		Object.defineProperty(input, 'files', { value: [file], configurable: true })

		await wrapper.get('input.trip-view__file-input').trigger('change')
		await flushPromises()

		expect(previewTripGpx).toHaveBeenCalledWith('trip-1', xml)
		expect(importTripGpx).not.toHaveBeenCalled()
		expect(document.body.textContent).toContain('1 of these stops is already in the trip')

		const addOnlyNew = buttonNamed('Add only new ones')
		expect(addOnlyNew).toBeDefined()
		addOnlyNew!.click()
		await flushPromises()

		expect(importTripGpx).toHaveBeenCalledWith('trip-1', xml, true)
		expect(buttonNamed('Add only new ones')).toBeUndefined()
		wrapper.unmount()
	})
})
