/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it } from 'vitest'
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

	it('leaves the cover out when its photo has no preview', async () => {
		const wrapper = mount(TripHeader, { props: { trip: aTrip(), photos: [aTripPhoto({ id: 'p1' })] } })

		await wrapper.find('.trip-header__cover').trigger('error')

		expect(wrapper.find('.trip-header__cover').exists()).toBe(false)
	})

	it('asks before deleting and tells that the photos stay', async () => {
		const wrapper = mount(TripHeader, { props: { trip: aTrip(), photos }, attachTo: '#content-vue' })

		await wrapper.get('button[aria-label="Delete"]').trigger('click')
		await flushPromises()

		expect(document.body.textContent).toContain('Your photos stay in Files.')
		buttonNamed('Delete trip')?.click()
		await flushPromises()
		expect(wrapper.emitted('delete')).toHaveLength(1)
		wrapper.unmount()
	})
})
