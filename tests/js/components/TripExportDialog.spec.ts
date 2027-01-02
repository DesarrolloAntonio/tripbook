/*!
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { ChecklistItem, TripBooking, TripDetails, TripExpense } from '../../../src/api/types.ts'
import type * as ExportHelpersModule from '../../../src/utils/export/exportHelpers.ts'

import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import TripExportDialog from '../../../src/components/TripExportDialog.vue'
import { daysWithStops, stopsOf } from '../../../src/models/tripStops.ts'

const {
	listBookingsMock,
	listExpensesMock,
	listChecklistMock,
	downloadTextFileMock,
	printHtmlDossierMock,
	resolveImageDataUrisMock,
	showSuccessMock,
	showInfoMock,
} = vi.hoisted(() => ({
	listBookingsMock: vi.fn<() => Promise<TripBooking[]>>(),
	listExpensesMock: vi.fn<() => Promise<TripExpense[]>>(),
	listChecklistMock: vi.fn<() => Promise<ChecklistItem[]>>(),
	downloadTextFileMock: vi.fn(),
	printHtmlDossierMock: vi.fn<(html: string, title: string) => Promise<void>>(),
	resolveImageDataUrisMock: vi.fn<() => Promise<Map<string, string>>>(),
	showSuccessMock: vi.fn(),
	showInfoMock: vi.fn(),
}))

vi.mock('@nextcloud/dialogs', () => ({
	showSuccess: showSuccessMock,
	showInfo: showInfoMock,
	showError: vi.fn(),
}))

vi.mock('../../../src/api/bookings.ts', () => ({
	listBookings: listBookingsMock,
}))

vi.mock('../../../src/api/expenses.ts', () => ({
	listExpenses: listExpensesMock,
}))

vi.mock('../../../src/api/checklists.ts', () => ({
	listChecklist: listChecklistMock,
}))

vi.mock('../../../src/utils/export/exportHelpers.ts', async (importOriginal) => {
	const actual = await importOriginal<typeof ExportHelpersModule>()
	return {
		...actual,
		downloadTextFile: downloadTextFileMock,
		printHtmlDossier: printHtmlDossierMock,
		resolveImageDataUris: resolveImageDataUrisMock,
	}
})

const NOW = '2026-07-01T10:00:00Z'

function makeTrip(): TripDetails {
	return {
		id: 'trip-1',
		version: 1,
		deleted: false,
		createdAt: NOW,
		updatedAt: NOW,
		name: 'Alps Road Trip',
		startDate: '2026-07-10',
		endDate: '2026-07-12',
		notes: 'Mountain drive',
		dayNotes: null,
		coverPhotoId: null,
		budgetAmount: 500,
		budgetCurrency: 'EUR',
		source: null,
		stops: [
			{
				id: 's1',
				version: 1,
				deleted: false,
				createdAt: NOW,
				updatedAt: NOW,
				tripId: 'trip-1',
				name: 'Innsbruck',
				placeId: null,
				match: null,
				note: null,
				date: '2026-07-10',
				latitude: 47.2692,
				longitude: 11.4041,
				position: 0,
			},
		],
		photos: [],
	}
}

function buttonNamed(name: string): HTMLButtonElement | undefined {
	return [...document.querySelectorAll('button')].find((button) => button.textContent?.trim() === name)
}

describe('TripExportDialog', () => {
	beforeEach(() => {
		listBookingsMock.mockResolvedValue([
			{
				id: 'b1',
				version: 1,
				deleted: false,
				createdAt: NOW,
				updatedAt: NOW,
				tripId: 'trip-1',
				kind: 'flight',
				title: 'LH1805',
				startDate: '2026-07-10',
				startTime: '07:15',
				endDate: null,
				endTime: null,
				location: 'MAD',
				endLocation: 'MUC',
				provider: 'Lufthansa',
				confirmationCode: 'ABC123',
				url: null,
				notes: null,
				fileIds: [],
				attachments: [],
				position: 0,
			},
		])
		listExpensesMock.mockResolvedValue([
			{
				id: 'e1',
				version: 1,
				deleted: false,
				createdAt: NOW,
				updatedAt: NOW,
				tripId: 'trip-1',
				category: 'food',
				title: 'Dinner',
				amount: 45,
				currency: 'EUR',
				date: '2026-07-10',
				notes: null,
				bookingId: null,
				fileIds: [],
				attachments: [],
				position: 0,
			},
		])
		listChecklistMock.mockResolvedValue([
			{
				id: 'c1',
				version: 1,
				deleted: false,
				createdAt: NOW,
				updatedAt: NOW,
				tripId: 'trip-1',
				category: 'Documents',
				label: 'Passport',
				quantity: 1,
				checked: false,
				position: 0,
			},
		])
		downloadTextFileMock.mockReset()
		printHtmlDossierMock.mockReset().mockResolvedValue()
		resolveImageDataUrisMock.mockReset().mockResolvedValue(new Map())
		showSuccessMock.mockReset()
		showInfoMock.mockReset()
	})

	afterEach(() => {
		document.body.replaceChildren()
	})

	it('loads trip sections and triggers PDF dossier printing by default', async () => {
		const trip = makeTrip()
		const stops = stopsOf(trip.stops, trip.photos, [])
		const days = daysWithStops(stops, trip.photos, { startDate: trip.startDate, endDate: trip.endDate })

		const wrapper = mount(TripExportDialog, {
			attachTo: document.body,
			props: {
				open: true,
				trip,
				days,
				stops,
				firstDate: '2026-07-10',
				figures: { days: 3, stops: 1, photos: 0, distanceM: null },
				distanceEstimated: false,
				route: null,
				places: [],
				coverPhotoId: null,
				captureMapImage: () => 'data:image/png;base64,MAP',
			},
		})

		await flushPromises()

		expect(document.body.textContent).toContain('Bookings (1)')
		expect(document.body.textContent).toContain('Expenses & budget (1)')
		expect(document.body.textContent).toContain('Checklist (1)')
		expect(document.body.textContent).toContain('Route map')

		const printBtn = buttonNamed('Print / Save as PDF')
		expect(printBtn).toBeDefined()
		printBtn!.click()
		await flushPromises()

		expect(printHtmlDossierMock).toHaveBeenCalledTimes(1)
		const [html, title] = printHtmlDossierMock.mock.calls[0]!
		expect(title).toBe('Alps Road Trip')
		expect(html).toContain('LH1805')
		expect(html).toContain('ABC123')
		expect(html).toContain('Dinner')
		expect(html).toContain('Passport')
		expect(html).toContain('data:image/png;base64,MAP')

		wrapper.unmount()
	})

	it('downloads Markdown when Markdown format is selected', async () => {
		const trip = makeTrip()
		const stops = stopsOf(trip.stops, trip.photos, [])
		const days = daysWithStops(stops, trip.photos, { startDate: trip.startDate, endDate: trip.endDate })

		const wrapper = mount(TripExportDialog, {
			attachTo: document.body,
			props: {
				open: true,
				trip,
				days,
				stops,
				firstDate: '2026-07-10',
				figures: { days: 3, stops: 1, photos: 0, distanceM: null },
				distanceEstimated: false,
				route: null,
				places: [],
				coverPhotoId: null,
			},
		})

		await flushPromises()

		const mdRadio = document.querySelector<HTMLInputElement>('input[type="radio"][value="markdown"]')
		expect(mdRadio).not.toBeNull()
		mdRadio!.click()
		await flushPromises()

		const downloadBtn = buttonNamed('Download Markdown')
		expect(downloadBtn).toBeDefined()
		downloadBtn!.click()
		await flushPromises()

		expect(downloadTextFileMock).toHaveBeenCalledTimes(1)
		const [content, filename, mime] = downloadTextFileMock.mock.calls[0] as [string, string, string]
		expect(filename).toBe('alps-road-trip.md')
		expect(mime).toContain('text/markdown')
		expect(content).toContain('# Alps Road Trip')
		expect(content).toContain('LH1805')

		wrapper.unmount()
	})

	it('downloads offline HTML when Offline HTML format is selected and supports Cancel', async () => {
		const trip = makeTrip()
		trip.photos = [
			{
				id: 'ph-1',
				version: 1,
				deleted: false,
				createdAt: NOW,
				updatedAt: NOW,
				tripId: 'trip-1',
				fileId: 10,
				externalSource: null,
				externalId: null,
				takenAt: '2026-07-10T10:00:00',
				latitude: 47.2692,
				longitude: 11.4041,
				stopId: 's1',
				hidden: false,
			},
		]
		const stops = stopsOf(trip.stops, trip.photos, [])
		const days = daysWithStops(stops, trip.photos, { startDate: trip.startDate, endDate: trip.endDate })

		const wrapper = mount(TripExportDialog, {
			attachTo: document.body,
			props: {
				open: true,
				trip,
				days,
				stops,
				firstDate: '2026-07-10',
				figures: { days: 3, stops: 1, photos: 1, distanceM: null },
				distanceEstimated: false,
				route: null,
				places: [],
				coverPhotoId: 'ph-1',
			},
		})

		await flushPromises()

		const htmlRadio = document.querySelector<HTMLInputElement>('input[type="radio"][value="html"]')
		htmlRadio!.click()
		await flushPromises()

		buttonNamed('Download HTML')!.click()
		await flushPromises()

		expect(downloadTextFileMock).toHaveBeenCalledTimes(1)
		const [content, filename, mime] = downloadTextFileMock.mock.calls[0] as [string, string, string]
		expect(filename).toBe('alps-road-trip.html')
		expect(mime).toContain('text/html')
		expect(content).toContain('<!DOCTYPE html>')
		expect(content).not.toContain('/ocs/v2.php/')
		// Cover + photo failed to embed (mock returned empty Map), so user & HTML are notified.
		expect(content).toContain('could not be embedded')
		expect(showInfoMock).toHaveBeenCalledTimes(1)

		wrapper.unmount()
	})

	it('waits for asynchronous map capture before exporting and lets user retry when capture fails', async () => {
		const trip = makeTrip()
		const stops = stopsOf(trip.stops, trip.photos, [])
		const days = daysWithStops(stops, trip.photos, { startDate: trip.startDate, endDate: trip.endDate })

		let resolveFirst!: (val: string | null) => void
		const captureMock = vi.fn<() => Promise<string | null>>()
			.mockImplementationOnce(() => new Promise((resolve) => {
				resolveFirst = resolve
			}))
			.mockResolvedValueOnce('data:image/png;base64,RETRIED_MAP')

		const wrapper = mount(TripExportDialog, {
			attachTo: document.body,
			props: {
				open: true,
				trip,
				days,
				stops,
				firstDate: '2026-07-10',
				figures: { days: 3, stops: 1, photos: 0, distanceM: null },
				distanceEstimated: false,
				route: null,
				places: [],
				coverPhotoId: null,
				hasMap: true,
				captureMapImage: captureMock,
			},
		})

		await flushPromises()
		expect(document.body.textContent).toContain('Route map (preparing…)')

		// First capture fails -> option stays visible and Retry button appears.
		resolveFirst(null)
		await flushPromises()
		expect(document.body.textContent).toContain('Could not capture the map image')
		const retryBtn = buttonNamed('Retry map capture')
		expect(retryBtn).toBeDefined()

		retryBtn!.click()
		await flushPromises()
		expect(captureMock).toHaveBeenCalledTimes(2)
		expect(document.body.textContent).not.toContain('Could not capture the map image')

		buttonNamed('Print / Save as PDF')!.click()
		await flushPromises()
		const [html] = printHtmlDossierMock.mock.calls[0]!
		expect(html).toContain('data:image/png;base64,RETRIED_MAP')

		wrapper.unmount()
	})
})
