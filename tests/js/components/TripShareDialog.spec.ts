/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { TripShare } from '../../../src/api/types.ts'
import type { TripStop } from '../../../src/models/tripStops.ts'

import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import TripShareDialog from '../../../src/components/TripShareDialog.vue'
import { createTripShare, deleteTripShare, getTripShare, updateTripShare } from '../../../src/api/trips.ts'
import { aStop, aTripPhoto } from '../fixtures.ts'

vi.mock('@nextcloud/dialogs')
vi.mock('../../../src/api/trips.ts')

const SHARE: TripShare = {
	tripId: 't1',
	token: 'abc123',
	url: 'https://cloud.example/index.php/apps/tripbook/s/abc123',
	showMap: true,
	showFigures: true,
	showDays: true,
	showNotes: false,
	showPhotos: true,
	createdAt: '2026-12-07T10:00:00Z',
	updatedAt: '2026-12-07T10:00:00Z',
}

function buttonNamed(name: string): HTMLButtonElement | undefined {
	return [...document.querySelectorAll('button')].find((candidate) => candidate.textContent?.trim() === name)
}

describe('TripShareDialog', () => {
	beforeEach(() => {
		document.body.replaceChildren()
		vi.resetAllMocks()
	})

	it('creates, updates, regenerates and revokes a public share link', async () => {
		vi.mocked(getTripShare).mockResolvedValue(null)
		vi.mocked(createTripShare).mockResolvedValue(SHARE)
		vi.mocked(updateTripShare)
			.mockResolvedValueOnce({ ...SHARE, showPhotos: false })
			.mockResolvedValueOnce({ ...SHARE, token: 'def456', url: 'https://cloud.example/index.php/apps/tripbook/s/def456', showPhotos: false })
		vi.mocked(deleteTripShare).mockResolvedValue({ revoked: true })

		const wrapper = mount(TripShareDialog, { props: { open: true, tripId: 't1' }, attachTo: document.body })
		await flushPromises()

		buttonNamed('Create public link')?.click()
		await flushPromises()
		expect(createTripShare).toHaveBeenCalledWith('t1', { showMap: true, showFigures: true, showDays: true, showNotes: false, showPhotos: true })
		expect(document.querySelector<HTMLInputElement>('input[readonly]')?.value).toBe(SHARE.url)

		const switches = wrapper.findAllComponents({ name: 'NcCheckboxRadioSwitch' })
		await switches[4]!.vm.$emit('update:modelValue', false)
		await flushPromises()
		expect(updateTripShare).toHaveBeenCalledWith('t1', { showPhotos: false })

		buttonNamed('New link')?.click()
		await flushPromises()
		expect(updateTripShare).toHaveBeenLastCalledWith('t1', { regenerate: true })
		expect(document.querySelector<HTMLInputElement>('input[readonly]')?.value).toContain('def456')

		buttonNamed('Stop sharing')?.click()
		await flushPromises()
		expect(deleteTripShare).not.toHaveBeenCalled()
		expect(document.body.textContent).toContain('Revoke this public link?')

		buttonNamed('Stop sharing')?.click()
		await flushPromises()
		expect(deleteTripShare).toHaveBeenCalledWith('t1')
		expect(buttonNamed('Create public link')).toBeDefined()
		wrapper.unmount()
	})

	it('warns when home is not configured and reports how many stops/photos are hidden when home is set', async () => {
		vi.mocked(getTripShare).mockResolvedValue(null)
		const noHome = mount(TripShareDialog, {
			props: { open: true, tripId: 't1', homeSet: false },
			attachTo: document.body,
		})
		await flushPromises()
		expect(document.body.textContent).toContain('No home location is set in Settings')
		noHome.unmount()

		const home = { lat: 40.4168, lon: -3.7038 }
		const nearStop: TripStop = {
			stop: aStop({ id: 's-near', tripId: 't1' }),
			number: 1,
			photos: [],
			position: { lat: 40.417, lon: -3.704 },
		}
		const nearPhoto = aTripPhoto({ id: 'p-near', tripId: 't1', stopId: 's-near', latitude: 40.417, longitude: -3.704 })
		const farPhoto = aTripPhoto({ id: 'p-far', tripId: 't1', stopId: null, latitude: 41.3874, longitude: 2.1686 })
		const withHome = mount(TripShareDialog, {
			props: { open: true, tripId: 't1', homeSet: true, home, stops: [nearStop], photos: [nearPhoto, farPhoto] },
			attachTo: document.body,
		})
		await flushPromises()
		expect(document.body.textContent).toContain('1 stop and 1 photo near your home will be excluded')
		withHome.unmount()
	})
})
