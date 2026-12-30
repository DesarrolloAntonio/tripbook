/*!
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { TripBooking } from '../../../src/api/types.ts'

import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import TripBookings from '../../../src/components/TripBookings.vue'
import { createBooking, deleteBooking, listBookings, updateBooking, uploadBookingAttachment } from '../../../src/api/bookings.ts'
import { pickFiles } from '../../../src/utils/pickFiles.ts'

vi.mock('@nextcloud/dialogs')
vi.mock('../../../src/api/bookings.ts')
vi.mock('../../../src/utils/pickFiles.ts')

function aBooking(overrides: Partial<TripBooking> = {}): TripBooking {
	return {
		id: 'b-1',
		version: 1,
		deleted: false,
		createdAt: '2026-12-28T10:00:00Z',
		updatedAt: '2026-12-28T10:00:00Z',
		tripId: 'trip-1',
		kind: 'flight',
		title: 'IB3162 MAD → LIS',
		startDate: '2026-08-12',
		startTime: '09:30',
		endDate: '2026-08-12',
		endTime: '10:45',
		location: 'Madrid (MAD)',
		endLocation: 'Lisbon (LIS)',
		provider: 'Iberia',
		confirmationCode: 'XYZ789',
		url: 'https://iberia.example/booking',
		notes: 'Window seat',
		fileIds: [42],
		attachments: [{ fileId: 42, name: 'boarding-pass.pdf', mime: 'application/pdf', size: 1024, etag: 'abc123', missing: false }],
		position: 0,
		...overrides,
	}
}

async function mountBookings(initial: TripBooking[] = []) {
	vi.mocked(listBookings).mockResolvedValue(initial)
	const wrapper = mount(TripBookings, {
		props: { tripId: 'trip-1', defaultStartDate: '2026-08-12' },
		global: { stubs: { teleport: true } },
	})
	await flushPromises()
	return wrapper
}

describe('TripBookings', () => {
	beforeEach(() => {
		vi.resetAllMocks()
	})

	it('displays bookings with schedule, confirmation code, and clickable Nextcloud Files links', async () => {
		const booking = aBooking({
			fileIds: [42, 99],
			attachments: [
				{ fileId: 42, name: 'boarding-pass.pdf', mime: 'application/pdf', size: 1024, etag: 'abc123', missing: false },
				{ fileId: 99, name: '', mime: null, size: null, etag: null, missing: true },
			],
		})
		const wrapper = await mountBookings([booking])

		expect(wrapper.find('.trip-bookings__count').text()).toBe('1')
		const exportLink = wrapper.findAll('a').find((a) => a.text().includes('Export .ics'))
		expect(exportLink?.attributes('href')).toContain('/trips/trip-1/ics')
		await wrapper.find('.trip-bookings__toggle').trigger('click')

		expect(wrapper.text()).toContain('IB3162 MAD → LIS')
		expect(wrapper.text()).toContain('Iberia')
		expect(wrapper.text()).toContain('2026-08-12 09:30 → 2026-08-12 10:45')
		expect(wrapper.text()).toContain('Madrid (MAD) → Lisbon (LIS)')
		expect(wrapper.text()).toContain('XYZ789')
		expect(wrapper.find('.trip-bookings__file-link').attributes('href')).toContain('/f/42')
		expect(wrapper.find('.trip-bookings__file-link').text()).toContain('boarding-pass.pdf')
		expect(wrapper.find('.trip-bookings__file-missing').text()).toContain('File no longer in Files')
	})

	it('creates a booking with attached Nextcloud Files, edits it, and deletes it', async () => {
		const wrapper = await mountBookings([])
		vi.mocked(pickFiles).mockResolvedValue([{ id: 77, name: 'hotel.pdf', path: '/Docs/hotel.pdf', mime: 'application/pdf' }])
		const created = aBooking({
			id: 'b-new',
			kind: 'lodging',
			title: 'Hotel Rossio',
			endLocation: null,
			fileIds: [77],
			attachments: [{ fileId: 77, name: 'hotel.pdf', mime: 'application/pdf', size: 512, etag: 'def456', missing: false }],
		})
		vi.mocked(createBooking).mockResolvedValue(created)

		const addBtn = wrapper.findAll('button').find((b) => b.text().includes('Add booking'))
		await addBtn!.trigger('click')
		await flushPromises()

		await wrapper.find('.booking-form__field--title input').setValue('Hotel Rossio')
		const attachBtn = wrapper.findAll('button').find((b) => b.text().includes('Attach from Files'))
		await attachBtn!.trigger('click')
		await flushPromises()
		expect(wrapper.find('.booking-form__file-name').text()).toBe('hotel.pdf')

		await wrapper.findComponent({ name: 'BookingDialog' }).vm.$emit('save', {
			kind: 'lodging',
			title: 'Hotel Rossio',
			fileIds: [77],
		})
		await flushPromises()
		expect(createBooking).toHaveBeenCalledWith('trip-1', { kind: 'lodging', title: 'Hotel Rossio', fileIds: [77] })
		expect(wrapper.findAll('.trip-bookings__card')).toHaveLength(1)

		// Edit existing booking.
		const updated = { ...created, title: 'Hotel Rossio Central' }
		vi.mocked(updateBooking).mockResolvedValue(updated)
		await wrapper.find('button[aria-label="Edit Hotel Rossio"]').trigger('click')
		await flushPromises()
		await wrapper.findComponent({ name: 'BookingDialog' }).vm.$emit('save', { title: 'Hotel Rossio Central' })
		await flushPromises()
		expect(updateBooking).toHaveBeenCalledWith('trip-1', 'b-new', { title: 'Hotel Rossio Central' })
		expect(wrapper.text()).toContain('Hotel Rossio Central')

		// Delete booking.
		vi.mocked(deleteBooking).mockResolvedValue({ id: 'b-new', version: 2 })
		await wrapper.find('button[aria-label="Delete Hotel Rossio Central"]').trigger('click')
		await flushPromises()
		expect(deleteBooking).toHaveBeenCalledWith('trip-1', 'b-new')
		expect(wrapper.findAll('.trip-bookings__card')).toHaveLength(0)
	})

	it('uploads pending attachment files when saving a booking', async () => {
		const wrapper = await mountBookings([])
		const created = aBooking({ id: 'b-up', title: 'Hotel Rome', fileIds: [], attachments: [] })
		const withDoc = aBooking({
			id: 'b-up',
			title: 'Hotel Rome',
			fileIds: [91],
			attachments: [{ fileId: 91, name: 'voucher.pdf', mime: 'application/pdf', size: 512, etag: 'etag-2', missing: false }],
		})
		vi.mocked(createBooking).mockResolvedValue(created)
		vi.mocked(uploadBookingAttachment).mockResolvedValue(withDoc)

		const addBtn = wrapper.findAll('button').find((b) => b.text().includes('Add booking'))
		await addBtn!.trigger('click')
		await flushPromises()

		const file = new File(['pdf-bytes'], 'voucher.pdf', { type: 'application/pdf' })
		await wrapper.findComponent({ name: 'BookingDialog' }).vm.$emit('save', {
			kind: 'lodging',
			title: 'Hotel Rome',
			fileIds: [],
		}, [file])
		await flushPromises()

		expect(uploadBookingAttachment).toHaveBeenCalledWith('trip-1', 'b-up', file)
		expect(wrapper.find('.trip-bookings__file-link').text()).toContain('voucher.pdf')
	})
})
