/*!
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type * as NextcloudAxios from '@nextcloud/axios'

import axios from '@nextcloud/axios'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createCategory, deleteCategory, updateCategory } from '../../../src/api/categories.ts'
import { createCollection, deleteCollection, updateCollection } from '../../../src/api/collections.ts'
import { geocode } from '../../../src/api/geocode.ts'
import { createMembership, deleteMembership, listMemberships } from '../../../src/api/memberships.ts'
import { addTripPhoto, createPhoto, deletePhoto, importPhoto, listPhotos, updatePhoto } from '../../../src/api/photos.ts'
import { createPlace, deletePlace, getPlace, listPlaces, listPlaceVisits, updatePlace } from '../../../src/api/places.ts'
import { updateSettings } from '../../../src/api/settings.ts'
import { removeTag, renameTag } from '../../../src/api/tags.ts'
import { confirmStopPlace, createStop, createTripShare, deleteStop, deleteTripShare, forgetStopPlace, getTripPlaces, getTripRoute, getTripShare, mergeStops, movePhoto, rejectStopPlace, renameStop, setPhotoHidden, splitStop, updateStop, updateStopNote, updateTrip, updateTripShare } from '../../../src/api/trips.ts'

vi.mock('@nextcloud/axios', async (importOriginal) => ({
	...await importOriginal<typeof NextcloudAxios>(),
	default: { request: vi.fn() },
}))

const request = vi.mocked(axios.request)

/** What the app sent: the method and the path under the API, and what a write carries. */
interface Sent {
	request: string
	ifMatch?: string
	body?: unknown
	params?: unknown
}

function sent(): Sent {
	const config = request.mock.calls.at(-1)?.[0]
	const headers = config?.headers as Record<string, string> | undefined
	const sentRequest: Sent = { request: `${config?.method} ${config?.url?.split('/api/v1')[1]}` }
	if (headers?.['If-Match'] !== undefined) {
		sentRequest.ifMatch = headers['If-Match']
	}
	if (config?.data !== undefined) {
		sentRequest.body = config.data
	}
	if (config?.params !== undefined) {
		sentRequest.params = config.params
	}
	return sentRequest
}

describe('the requests of the API modules', () => {
	beforeEach(() => {
		request.mockReset()
		request.mockResolvedValue({ status: 200, headers: {}, data: { ocs: { meta: {}, data: [] } } })
	})

	// Without the version an edit would overwrite what changed meanwhile instead of getting a 412.
	it.each([
		['a place', () => updatePlace('p1', { name: 'Lake' }, 4), 'PUT /places/p1', { name: 'Lake' }],
		['a collection', () => updateCollection('c1', { name: 'North' }, 4), 'PUT /collections/c1', { name: 'North' }],
		['a category', () => updateCategory('k1', { color: 'green' }, 4), 'PUT /categories/k1', { color: 'green' }],
		['a photo', () => updatePhoto('f1', { caption: 'Dusk' }, 4), 'PUT /photos/f1', { caption: 'Dusk' }],
		['a trip', () => updateTrip('t1', { name: 'Alps' }, 4), 'PUT /trips/t1', { name: 'Alps' }],
		['a stop', () => renameStop('s1', 'Summit', 4), 'PUT /stops/s1', { name: 'Summit' }],
		['a hidden trip photo', () => setPhotoHidden('tp1', true, 4), 'PUT /trip-photos/tp1', { hidden: true }],
		['a moved trip photo', () => movePhoto('tp1', 's2', 4), 'PUT /trip-photos/tp1', { stopId: 's2' }],
		['a stop that was not at a place', () => rejectStopPlace('s1', 'p1', 4), 'PUT /stops/s1', { placeId: 'p1', match: 'rejected' }],
		['a stop nothing is decided about any more', () => forgetStopPlace('s1', 4), 'PUT /stops/s1', { placeId: null, match: null }],
	])('an edit of %s carries the version it is based on', async (_entity, edit, expectedRequest, body) => {
		await edit()

		expect(sent()).toEqual({ request: expectedRequest, ifMatch: '"4"', body })
	})

	it.each([
		['a place', () => createPlace({ name: 'Lake' }), 'POST /places', { name: 'Lake' }],
		['a collection', () => createCollection({ name: 'North', description: null }), 'POST /collections', { name: 'North', description: null }],
		['a category', () => createCategory({ name: 'Bars' }), 'POST /categories', { name: 'Bars' }],
		['a membership', () => createMembership('p1', 'c1'), 'POST /memberships', { placeId: 'p1', collectionId: 'c1' }],
		['a photo', () => createPhoto('p1', { position: 2 }), 'POST /places/p1/photos', { position: 2 }],
		['an imported photo', () => importPhoto('p1', { fullUrl: 'https://upload.example/a.jpg', pageUrl: 'https://commons.example/a', author: 'Ana', license: 'CC0' }), 'POST /places/p1/photos/import', { fullUrl: 'https://upload.example/a.jpg', pageUrl: 'https://commons.example/a', author: 'Ana', license: 'CC0' }],
		['merged stops', () => mergeStops('s1', 's2'), 'POST /stops/s1/merge', { intoId: 's2' }],
		['a split stop', () => splitStop('s1', 'tp3'), 'POST /stops/s1/split', { fromPhotoId: 'tp3' }],
		['the place of a stop', () => confirmStopPlace('s1', 'p1'), 'POST /stops/s1/place', { placeId: 'p1' }],
		['a photo of a trip', () => addTripPhoto('p1', 'tp3'), 'POST /places/p1/photos/from-trip', { tripPhotoId: 'tp3' }],
		['the settings', () => updateSettings({ photoFolder: 'Trips' }), 'PUT /settings', { photoFolder: 'Trips' }],
	])('%s is written with its fields as the body', async (_entity, write, expectedRequest, body) => {
		await write()

		expect(sent()).toEqual({ request: expectedRequest, body })
	})

	it.each([
		['a place', () => deletePlace('p1'), 'DELETE /places/p1'],
		['a collection', () => deleteCollection('c1'), 'DELETE /collections/c1'],
		['a category', () => deleteCategory('k1'), 'DELETE /categories/k1'],
		['a membership', () => deleteMembership('m1'), 'DELETE /memberships/m1'],
		['a photo', () => deletePhoto('f1'), 'DELETE /photos/f1'],
	])('%s is deleted by its id', async (_entity, remove, expectedRequest) => {
		await remove()

		expect(sent()).toEqual({ request: expectedRequest })
	})

	it.each([
		['the places of a trip', () => getTripPlaces('t1'), 'GET /trips/t1/places'],
		['the visits to a place', () => listPlaceVisits('p1'), 'GET /places/p1/visits'],
	])('%s are read by its id', async (_what, read, expectedRequest) => {
		await read()

		expect(sent()).toEqual({ request: expectedRequest })
	})

	it('an id is encoded into the path, whatever it holds', async () => {
		await getPlace('../settings?x=1')

		expect(sent().request).toBe('GET /places/..%2Fsettings%3Fx%3D1')
	})

	it('places are listed with their filter, a page at a time, and tell how many the drive limit hid', async () => {
		request.mockResolvedValue({ status: 200, headers: { 'X-Tripbook-Hidden-No-Travel': '3' }, data: { ocs: { meta: {}, data: [] } } })

		const page = await listPlaces({ category: 'hotel', maxDriveSeconds: 3600, tags: ['beach', 'kids'] }, 200, 400)

		expect(sent()).toEqual({ request: 'GET /places', params: { category: 'hotel', maxDriveSeconds: 3600, tags: ['beach', 'kids'], limit: 200, offset: 400 } })
		expect(page).toEqual({ items: [], hiddenNoTravel: 3 })
	})

	it('memberships and photos are read for the place asked for', async () => {
		await listMemberships({ placeId: 'p1' })
		expect(sent()).toMatchObject({ request: 'GET /memberships', params: { placeId: 'p1', offset: 0 } })

		await listPhotos('p1')
		expect(sent()).toEqual({ request: 'GET /places/p1/photos' })
	})

	it('a tag goes in the body, as it may hold any character, and the answer is how many places changed', async () => {
		request.mockResolvedValue({ status: 200, headers: {}, data: { ocs: { meta: {}, data: { places: 7 } } } })

		expect(await renameTag('a/b', 'c')).toBe(7)
		expect(sent()).toEqual({ request: 'POST /tags/rename', body: { tag: 'a/b', name: 'c' } })
		expect(await removeTag('a/b')).toBe(7)
		expect(sent()).toEqual({ request: 'POST /tags/remove', body: { tag: 'a/b' } })
	})

	it('a location search sends what was typed as the query', async () => {
		await geocode('Ávila & more')

		expect(sent()).toEqual({ request: 'GET /geocode', params: { q: 'Ávila & more' } })
	})

	it('a trip route asks for the whole trip or for a single day', async () => {
		await getTripRoute('t1')
		expect(sent()).toEqual({ request: 'GET /trips/t1/route' })

		await getTripRoute('t1', '2026-08-12')
		expect(sent()).toEqual({ request: 'GET /trips/t1/route', params: { day: '2026-08-12' } })
	})

	it('manual stops can be created, annotated and deleted', async () => {
		await createStop('t1', { placeId: 'p1', date: '2026-07-13', note: 'Lake' })
		expect(sent()).toEqual({ request: 'POST /trips/t1/stops', body: { placeId: 'p1', date: '2026-07-13', note: 'Lake' } })

		await updateStopNote('s1', 'Updated', 3)
		expect(sent()).toEqual({ request: 'PUT /stops/s1', ifMatch: '"3"', body: { note: 'Updated' } })

		await updateStop('s1', { date: '2026-07-14', latitude: 47.5, longitude: 13.6, position: 1 }, 4)
		expect(sent()).toEqual({ request: 'PUT /stops/s1', ifMatch: '"4"', body: { date: '2026-07-14', latitude: 47.5, longitude: 13.6, position: 1 } })

		await deleteStop('s1')
		expect(sent()).toEqual({ request: 'DELETE /stops/s1' })
	})

	it('trip share links can be read, created, updated and revoked', async () => {
		await getTripShare('t1')
		expect(sent()).toEqual({ request: 'GET /trips/t1/share' })

		await createTripShare('t1', { showNotes: false })
		expect(sent()).toEqual({ request: 'POST /trips/t1/share', body: { showNotes: false } })

		await updateTripShare('t1', { showPhotos: false, regenerate: true })
		expect(sent()).toEqual({ request: 'PUT /trips/t1/share', body: { showPhotos: false, regenerate: true } })

		await deleteTripShare('t1')
		expect(sent()).toEqual({ request: 'DELETE /trips/t1/share' })
	})
})
