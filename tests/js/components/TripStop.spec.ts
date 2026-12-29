/*!
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { StopPlaceLink } from '../../../src/models/stopPlaces.ts'
import type { TripStop as ShownStop } from '../../../src/models/tripStops.ts'

import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import TripStop from '../../../src/components/TripStop.vue'
import { stopsOf } from '../../../src/models/tripStops.ts'
import { routes } from '../../../src/router.ts'
import { aPlace, aStop, aTripPhoto } from '../fixtures.ts'

const [before, geysir, after] = stopsOf(
	[aStop({ id: 'before' }), aStop({ id: 'geysir', name: 'Geysir' }), aStop({ id: 'after' })],
	[
		aTripPhoto({ id: 'a', stopId: 'before', takenAt: '2026-08-12T08:00:00' }),
		aTripPhoto({ id: 'b', stopId: 'geysir', takenAt: '2026-08-12T10:05:00' }),
		aTripPhoto({ id: 'c', stopId: 'geysir', takenAt: '2026-08-12T11:30:00' }),
		aTripPhoto({ id: 'd', stopId: 'after', takenAt: null }),
	],
) as [ShownStop, ShownStop, ShownStop]

function mountStop(stop: ShownStop, previous: ShownStop | null = null, next: ShownStop | null = null, place: StopPlaceLink | null = null) {
	const router = createRouter({ history: createMemoryHistory(), routes })
	return mount(TripStop, { props: { stop, previous, next, place }, attachTo: document.body, global: { plugins: [router] } })
}

function withDecision(stop: ShownStop, match: 'confirmed' | 'rejected'): ShownStop {
	return { ...stop, stop: { ...stop.stop, placeId: 'geysir', match } }
}

function menuButtons(): HTMLButtonElement[] {
	return [...document.querySelectorAll<HTMLButtonElement>('[role="menu"] button')]
}

function menuEntries(): string[] {
	return menuButtons().map((entry) => entry.textContent?.trim() ?? '')
}

/** The menu opens in a popover, a moment after the click. */
async function openMenu(wrapper: ReturnType<typeof mountStop>): Promise<void> {
	await wrapper.get('button[aria-label="Stop actions"]').trigger('click')
	await vi.waitFor(() => expect(menuButtons()).not.toHaveLength(0))
}

async function chooseInMenu(wrapper: ReturnType<typeof mountStop>, entry: string): Promise<void> {
	await openMenu(wrapper)
	menuButtons().find((button) => button.textContent?.trim() === entry)!.click()
	await flushPromises()
}

async function typeName(wrapper: ReturnType<typeof mountStop>, name: string): Promise<void> {
	await wrapper.get('button[aria-label="Edit Name of the stop"]').trigger('click')
	await wrapper.get('input').setValue(name)
	await wrapper.get('form').trigger('submit')
}

describe('TripStop', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		document.body.replaceChildren(Object.assign(document.createElement('div'), { id: 'content-vue' }))
	})

	it('shows its number, name, times and photos', () => {
		const wrapper = mountStop(geysir)

		expect(wrapper.get('.trip-stop__number').text()).toBe('2')
		expect(wrapper.get('h4').text()).toBe('Geysir')
		// Intl spaces a range with thin spaces.
		expect(wrapper.get('.trip-stop__details').text().replace(/\s/g, ' ')).toBe('10:05 – 11:30 AM · 2 photos')
		expect(wrapper.findAll('.trip-photo-tile')).toHaveLength(2)
	})

	it('emits focusStop when clicking the stop number of a located stop', async () => {
		const [located] = stopsOf(
			[aStop({ id: 'geysir', name: 'Geysir' })],
			[aTripPhoto({ id: 'b', stopId: 'geysir', takenAt: '2026-08-12T10:05:00', latitude: 64.31, longitude: -20.3 })],
		)
		const wrapper = mountStop(located!)

		await wrapper.get('button.trip-stop__number').trigger('click')
		expect(wrapper.emitted('focusStop')).toEqual([[]])
		wrapper.unmount()
	})

	it('is called by its number while it has no name, and tells no times without dated photos', () => {
		expect(mountStop(before).get('h4').text()).toBe('Stop 1')
		expect(mountStop(after).get('.trip-stop__details').text()).toBe('1 photo')
	})

	it('renames to what was typed, and gives an emptied name back to the server', async () => {
		const wrapper = mountStop(geysir)

		await typeName(wrapper, '  Strokkur ')
		await typeName(wrapper, 'Geysir')
		await typeName(wrapper, '  ')

		expect(wrapper.emitted('rename')).toEqual([['Strokkur'], [null]])
	})

	it('merges into the earlier stop of the two', async () => {
		const wrapper = mountStop(geysir, before, after)
		await chooseInMenu(wrapper, 'Merge with the previous stop')
		expect(wrapper.emitted('merge')).toEqual([['geysir', 'before']])
		wrapper.unmount()

		const again = mountStop(geysir, before, after)
		await chooseInMenu(again, 'Merge with the next stop')
		expect(again.emitted('merge')).toEqual([['after', 'geysir']])
		again.unmount()
	})

	it('offers only the merges that there are', async () => {
		const first = mountStop(before, null, geysir)
		await openMenu(first)
		expect(menuEntries()).toEqual(['Upload photos', 'Add photos from Files', 'Add note', 'Edit date and location', 'Save as place', 'Merge with the next stop', 'Delete stop'])
		first.unmount()

		const alone = mountStop(geysir)
		await openMenu(alone)
		expect(menuEntries()).toEqual(['Upload photos', 'Add photos from Files', 'Add note', 'Edit date and location', 'Save as place', 'Delete stop'])
	})

	it('shows inline Upload photos and From Files buttons on stops without photos', async () => {
		const [emptyStop] = stopsOf([aStop({ id: 'restaurant', name: 'Trattoria' })], [])
		const wrapper = mountStop(emptyStop!)

		const uploadBtn = wrapper.findAll('.trip-stop__photo-actions button').find((b) => b.text().includes('Upload photos'))
		const filesBtn = wrapper.findAll('.trip-stop__photo-actions button').find((b) => b.text().includes('From Files'))
		expect(uploadBtn).toBeDefined()
		expect(filesBtn).toBeDefined()

		await uploadBtn!.trigger('click')
		await filesBtn!.trigger('click')
		expect(wrapper.emitted('uploadPhotos')).toHaveLength(1)
		expect(wrapper.emitted('addFiles')).toHaveLength(1)
		wrapper.unmount()
	})

	it('emits reorder and edit actions from the menu', async () => {
		const router = createRouter({ history: createMemoryHistory(), routes })
		const wrapper = mount(TripStop, {
			props: { stop: geysir, previous: before, next: after, place: null, canMoveUp: true, canMoveDown: true },
			attachTo: document.body,
			global: { plugins: [router] },
		})

		await chooseInMenu(wrapper, 'Move earlier')
		await chooseInMenu(wrapper, 'Move later')
		await chooseInMenu(wrapper, 'Edit date and location')

		expect(wrapper.emitted('moveUp')).toHaveLength(1)
		expect(wrapper.emitted('moveDown')).toHaveLength(1)
		expect(wrapper.emitted('editDetails')).toHaveLength(1)
		wrapper.unmount()
	})

	it('asks before deleting a stop from its menu', async () => {
		const wrapper = mountStop(geysir)
		await chooseInMenu(wrapper, 'Delete stop')
		await flushPromises()

		expect(document.body.textContent).toContain('Your photos stay in the trip.')
		expect(wrapper.emitted('delete')).toBeUndefined()
		const confirm = [...document.querySelectorAll<HTMLButtonElement>('.modal-wrapper button')].find((button) => button.textContent?.trim() === 'Delete stop')
		confirm?.click()
		await flushPromises()

		expect(wrapper.emitted('delete')).toEqual([[]])
		wrapper.unmount()
	})

	it('edits a stop note from its menu', async () => {
		const wrapper = mountStop(geysir)
		await chooseInMenu(wrapper, 'Add note')
		await wrapper.get('textarea').setValue('Hot springs')
		await wrapper.get('form').trigger('submit')

		expect(wrapper.emitted('saveNote')).toEqual([['Hot springs']])
		wrapper.unmount()
	})

	it('can be saved as a place, unless it is at one already', async () => {
		const wrapper = mountStop(geysir)
		await chooseInMenu(wrapper, 'Save as place')
		expect(wrapper.emitted('saveAsPlace')).toEqual([[]])
		wrapper.unmount()

		const confirmed = mountStop(withDecision(geysir, 'confirmed'))
		await openMenu(confirmed)
		expect(menuEntries()).not.toContain('Save as place')
	})

	it('asks about the suggested place and passes on what the user answers', async () => {
		const wrapper = mountStop(geysir, null, null, { kind: 'suggested', place: aPlace({ id: 'p1', name: 'Geysir' }) })
		const [yes, no] = wrapper.findAll('.stop-place button')

		await yes!.trigger('click')
		await no!.trigger('click')

		expect(wrapper.emitted('decidePlace')).toEqual([
			[{ kind: 'confirm', stop: geysir.stop, placeId: 'p1' }],
			[{ kind: 'reject', stop: geysir.stop, placeId: 'p1' }],
		])
	})

	it.each([
		['confirmed', 'Unlink from the place'],
		['rejected', 'Suggest a place again'],
	] as const)('takes back a %s place from its menu', async (match, entry) => {
		const decided = withDecision(geysir, match)
		const wrapper = mountStop(decided)
		await chooseInMenu(wrapper, entry)

		expect(wrapper.emitted('decidePlace')).toEqual([[{ kind: 'undecide', stop: decided.stop }]])
	})
})
