/*!
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import TripHeader from '../../../src/components/TripHeader.vue'
import { aTrip, aTripPhoto } from '../fixtures.ts'

const photos = [
	aTripPhoto({ id: 'late', takenAt: '2026-08-19T20:00:00' }),
	aTripPhoto({ id: 'first', takenAt: '2026-08-12T08:00:00' }),
	aTripPhoto({ id: 'hidden', takenAt: '2026-08-01T08:00:00', hidden: true }),
]

function buttonNamed(name: string): HTMLButtonElement | undefined {
	return [...document.querySelectorAll('button')].find((button) => button.textContent?.trim() === name)
}

function coverPhoto(wrapper: ReturnType<typeof mount>): string | undefined {
	return wrapper.find('img').attributes('src')?.match(/trip-photos\/(\w+)/)?.[1]
}

describe('TripHeader', () => {
	beforeEach(() => {
		document.body.replaceChildren(Object.assign(document.createElement('div'), { id: 'content-vue' }))
	})

	it('shows the name and the range of the visible photos', () => {
		const wrapper = mount(TripHeader, { props: { trip: aTrip({ name: 'Iceland' }), photos } })

		expect(wrapper.get('h2').text()).toBe('Iceland')
		// Intl spaces some ranges with thin spaces.
		expect(wrapper.text().replace(/\s/g, ' ')).toContain('Aug 12 – 19, 2026')
	})

	it('shows the chosen cover, else the first visible photo', () => {
		expect(coverPhoto(mount(TripHeader, { props: { trip: aTrip({ coverPhotoId: 'late' }), photos } }))).toBe('late')
		expect(coverPhoto(mount(TripHeader, { props: { trip: aTrip(), photos } }))).toBe('first')
		expect(mount(TripHeader, { props: { trip: aTrip(), photos: [] } }).find('img').exists()).toBe(false)
	})

	it('leaves the cover out when its photo has no preview, while keeping Change cover accessible', async () => {
		const wrapper = mount(TripHeader, { props: { trip: aTrip(), photos: [aTripPhoto({ id: 'p1' })] } })

		await wrapper.find('.trip-header__cover').trigger('error')

		expect(wrapper.find('.trip-header__cover').exists()).toBe(false)
		const changeCover = wrapper.get('.trip-header__change-cover')
		expect(changeCover.classes()).toContain('trip-header__change-cover--standalone')
		await changeCover.trigger('click')
		expect(wrapper.emitted('changeCover')).toHaveLength(1)
	})

	it('shows Change cover only when visible photos exist and emits changeCover on click', async () => {
		const withPhotos = mount(TripHeader, { props: { trip: aTrip(), photos } })
		await withPhotos.get('.trip-header__change-cover').trigger('click')
		expect(withPhotos.emitted('changeCover')).toHaveLength(1)

		const hiddenOnly = mount(TripHeader, { props: { trip: aTrip(), photos: [aTripPhoto({ id: 'h1', hidden: true })] } })
		expect(hiddenOnly.find('.trip-header__change-cover').exists()).toBe(false)
	})

	it('asks before deleting and tells that the photos stay', async () => {
		const wrapper = mount(TripHeader, { props: { trip: aTrip(), photos }, attachTo: '#content-vue' })

		await wrapper.get('button[aria-label="Trip actions"]').trigger('click')
		await vi.waitFor(() => expect(buttonNamed('Delete')).toBeDefined())
		buttonNamed('Delete')?.click()
		await flushPromises()

		expect(document.body.textContent).toContain('Your photos stay in Files.')
		buttonNamed('Delete trip')?.click()
		await flushPromises()
		expect(wrapper.emitted('delete')).toHaveLength(1)
		wrapper.unmount()
	})

	it('offers Add new photos when sourced and Hidden photos when any are hidden', async () => {
		const wrapper = mount(TripHeader, {
			props: { trip: aTrip({ source: { kind: 'folder', ref: '42' } }), photos },
			attachTo: '#content-vue',
		})

		await wrapper.get('button[aria-label="Trip actions"]').trigger('click')
		await vi.waitFor(() => expect(buttonNamed('Add new photos')).toBeDefined())
		expect(buttonNamed('Hidden photos (1)')).toBeDefined()
		buttonNamed('Add new photos')?.click()
		await flushPromises()
		expect(wrapper.emitted('addNewPhotos')).toHaveLength(1)
		wrapper.unmount()
	})

	it('offers Edit dates and Add photos when a trip has no photo source yet', async () => {
		const wrapper = mount(TripHeader, {
			props: { trip: aTrip({ source: null }), photos: [] },
			attachTo: '#content-vue',
		})

		await wrapper.get('button[aria-label="Trip actions"]').trigger('click')
		await vi.waitFor(() => expect(buttonNamed('Edit dates')).toBeDefined())
		expect(buttonNamed('Add photos')).toBeDefined()
		buttonNamed('Edit dates')?.click()
		await flushPromises()
		expect(wrapper.emitted('editDates')).toHaveLength(1)
		wrapper.unmount()
	})

	it('offers Export dossier and Print in Trip actions and emits each when clicked', async () => {
		const wrapper = mount(TripHeader, {
			props: { trip: aTrip(), photos },
			attachTo: '#content-vue',
		})

		await wrapper.get('button[aria-label="Trip actions"]').trigger('click')
		await vi.waitFor(() => expect(buttonNamed('Export dossier (PDF / HTML)…')).toBeDefined())
		buttonNamed('Export dossier (PDF / HTML)…')?.click()
		await flushPromises()

		expect(wrapper.emitted('exportDossier')).toHaveLength(1)

		await wrapper.get('button[aria-label="Trip actions"]').trigger('click')
		await vi.waitFor(() => expect(buttonNamed('Print')).toBeDefined())
		buttonNamed('Print')?.click()
		await flushPromises()

		expect(wrapper.emitted('print')).toHaveLength(1)
		wrapper.unmount()
	})

	it('offers Export calendar (.ics) link in Trip actions', async () => {
		const wrapper = mount(TripHeader, {
			props: { trip: aTrip({ id: 'trip-42' }), photos },
			attachTo: '#content-vue',
		})

		await wrapper.get('button[aria-label="Trip actions"]').trigger('click')
		await vi.waitFor(() => {
			const link = [...document.querySelectorAll('a')].find((a) => a.textContent?.trim() === 'Export calendar (.ics)')
			expect(link).toBeDefined()
			expect(link?.getAttribute('href')).toContain('/trips/trip-42/ics')
		})
		wrapper.unmount()
	})
})
