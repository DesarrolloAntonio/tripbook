/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { TripShare } from '../../../src/api/types.ts'

import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import TripShareDialog from '../../../src/components/TripShareDialog.vue'
import { createTripShare, deleteTripShare, getTripShare, updateTripShare } from '../../../src/api/trips.ts'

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
})
