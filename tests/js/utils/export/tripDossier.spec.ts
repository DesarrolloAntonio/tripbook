/*!
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { ChecklistItem, Place, TripBooking, TripDetails, TripExpense, TripPhoto } from '../../../../src/api/types.ts'
import type { TripExportData } from '../../../../src/utils/export/tripDossier.ts'

import { describe, expect, it } from 'vitest'
import { daysWithStops, stopsOf } from '../../../../src/models/tripStops.ts'
import {
	buildTripDossierBodyHtml,
	buildTripMarkdown,
	buildTripStandaloneHtml,
	collectTripExportPhotoEntries,
	DEFAULT_TRIP_EXPORT_OPTIONS,
	dossierDateRange,
} from '../../../../src/utils/export/tripDossier.ts'

const NOW = '2026-07-01T10:00:00Z'

function makePhoto(id: string, stopId: string, takenAt: string): TripPhoto {
	return {
		id,
		version: 1,
		deleted: false,
		createdAt: NOW,
		updatedAt: NOW,
		tripId: 't1',
		fileId: 100,
		externalSource: null,
		externalId: null,
		takenAt,
		latitude: 47.2692,
		longitude: 11.4041,
		stopId,
		hidden: false,
	}
}

function sampleTripData(): TripExportData {
	const photos = [
		makePhoto('p1', 's1', '2026-07-10T09:00:00'),
		makePhoto('p2', 's1', '2026-07-10T09:05:00'),
		makePhoto('p3', 's1', '2026-07-10T09:10:00'),
		makePhoto('p4', 's1', '2026-07-10T09:15:00'),
		makePhoto('p5', 's1', '2026-07-10T09:20:00'),
	]
	const trip: TripDetails = {
		id: 't1',
		version: 1,
		deleted: false,
		createdAt: NOW,
		updatedAt: NOW,
		name: 'Alps Road Trip <2026>',
		startDate: '2026-07-10',
		endDate: '2026-07-12',
		notes: 'Buy **vignette** before crossing.',
		dayNotes: { '2026-07-10': 'Early start from Munich.' },
		coverPhotoId: 'p1',
		budgetAmount: 1000,
		budgetCurrency: 'EUR',
		source: null,
		stops: [
			{
				id: 's1',
				version: 1,
				deleted: false,
				createdAt: NOW,
				updatedAt: NOW,
				tripId: 't1',
				name: 'Innsbruck Old Town',
				placeId: 'pl1',
				match: 'confirmed',
				note: 'Walk along Maria-Theresien-Straße.',
				date: '2026-07-10',
				latitude: 47.2692,
				longitude: 11.4041,
				position: 0,
			},
		],
		photos,
	}
	const places: Place[] = [
		{
			id: 'pl1',
			version: 1,
			deleted: false,
			createdAt: NOW,
			updatedAt: NOW,
			name: 'Innsbruck',
			description: null,
			latitude: 47.2692,
			longitude: 11.4041,
			locationText: 'Tyrol, Austria',
			category: 'place',
			status: 'visited',
			rating: 5,
			link: null,
			sourceUrl: null,
			tags: [],
			coverPhotoId: null,
		},
	]
	const stops = stopsOf(trip.stops, trip.photos, places)
	const days = daysWithStops(stops, trip.photos, { startDate: trip.startDate, endDate: trip.endDate })
	const bookings: TripBooking[] = [
		{
			id: 'b1',
			version: 1,
			deleted: false,
			createdAt: NOW,
			updatedAt: NOW,
			tripId: 't1',
			kind: 'flight',
			title: 'LH1805 Madrid → Munich',
			startDate: '2026-07-10',
			startTime: '07:15',
			endDate: '2026-07-10',
			endTime: '09:50',
			location: 'MAD T2',
			endLocation: 'MUC T2',
			provider: 'Lufthansa',
			confirmationCode: 'K7P9QM',
			url: 'https://lufthansa.example/booking/K7P9QM',
			notes: 'Seat 14A',
			fileIds: [],
			attachments: [],
			position: 0,
		},
	]
	const expenses: TripExpense[] = [
		{
			id: 'e1',
			version: 1,
			deleted: false,
			createdAt: NOW,
			updatedAt: NOW,
			tripId: 't1',
			category: 'lodging',
			title: 'Hotel Goldener Adler',
			amount: 240,
			currency: 'EUR',
			date: '2026-07-10',
			notes: 'Breakfast included',
			bookingId: null,
			fileIds: [],
			attachments: [],
			position: 0,
		},
	]
	const checklist: ChecklistItem[] = [
		{
			id: 'c1',
			version: 1,
			deleted: false,
			createdAt: NOW,
			updatedAt: NOW,
			tripId: 't1',
			category: 'Documents',
			label: 'Passport',
			quantity: 2,
			checked: true,
			position: 0,
		},
		{
			id: 'c2',
			version: 1,
			deleted: false,
			createdAt: NOW,
			updatedAt: NOW,
			tripId: 't1',
			category: 'Documents',
			label: 'Driving licence',
			quantity: 1,
			checked: false,
			position: 1,
		},
	]
	return {
		trip,
		days,
		stops,
		firstDate: '2026-07-10',
		figures: { days: 3, stops: 1, photos: 5, distanceM: 120_000 },
		distanceEstimated: false,
		route: null,
		places,
		bookings,
		expenses,
		checklist,
		coverPhotoId: 'p1',
		coverPhotoUrl: '/preview/p1-cover',
		mapImageDataUrl: 'data:image/png;base64,AAAA',
		photoUrlFor: (id) => `/preview/${id}`,
		generatedAt: new Date(2026, 6, 15),
	}
}

describe('tripDossier', () => {
	it('builds a full Markdown dossier including bookings, expenses, checklist and itinerary', () => {
		const md = buildTripMarkdown(sampleTripData(), DEFAULT_TRIP_EXPORT_OPTIONS)
		expect(md).toContain('# Alps Road Trip <2026>')
		expect(md).toContain('Buy **vignette** before crossing.')
		expect(md).toContain('LH1805 Madrid → Munich')
		expect(md).toContain('`K7P9QM`')
		expect(md).toContain('Hotel Goldener Adler')
		expect(md).toContain('- [x] Passport ×2')
		expect(md).toContain('- [ ] Driving licence')
		expect(md).toContain('Innsbruck Old Town')
		expect(md).toContain('Tyrol, Austria')
		expect(md).toContain('https://www.google.com/maps/search/?api=1&query=47.2692,11.4041')
		expect(md).toContain('2026-07-15')
	})

	it('respects section toggles to exclude private expenses and checklist', () => {
		const md = buildTripMarkdown(sampleTripData(), {
			...DEFAULT_TRIP_EXPORT_OPTIONS,
			includeExpenses: false,
			includeChecklist: false,
		})
		expect(md).toContain('LH1805 Madrid → Munich')
		expect(md).not.toContain('Hotel Goldener Adler')
		expect(md).not.toContain('Passport')
	})

	it('renders editorial cover, overview table, day mosaic, vertical timeline and capped photo highlights', () => {
		const html = buildTripDossierBodyHtml(sampleTripData(), DEFAULT_TRIP_EXPORT_OPTIONS)
		expect(html).toContain('tb-cover')
		expect(html).toContain('tb-cover__hero')
		expect(html).toContain('tb-cover__masthead')
		expect(html).toContain('tb-cover__base')
		expect(html).toContain('tb-day-numeral')
		expect(html).toContain('Alps Road Trip &lt;2026&gt;')
		expect(html).toContain('data:image/png;base64,AAAA')
		expect(html).toContain('tb-overview-table')
		expect(html).toContain('tb-overview-places')
		expect(html).toContain('tb-day-mosaic')
		expect(html).toContain('tb-timeline')
		expect(html).not.toContain('tb-tl-entry--keep')
		expect(html).toContain('tb-tl-entry__head--with-gallery')
		expect(html).toContain('tb-photo-row--4')
		expect(html).toContain('tb-day-note-card')
		expect(html).toContain('tb-check-box--done')
		expect(html).not.toContain('<input type="checkbox"')
		expect(html).toContain('K7P9QM')
		expect(html).toContain('/preview/p4')
		expect(html).not.toContain('/preview/p5')
		expect(html).toContain('+1 more photo')
	})

	it('collects cover and highlights for offline embedding and omits them when photoMode is none', () => {
		const data = sampleTripData()
		const highlights = collectTripExportPhotoEntries(data, DEFAULT_TRIP_EXPORT_OPTIONS)
		expect(highlights.map(([k]) => k)).toEqual(['cover', 'p1', 'p2', 'p3', 'p4'])

		const all = collectTripExportPhotoEntries(data, { ...DEFAULT_TRIP_EXPORT_OPTIONS, photoMode: 'all' })
		expect(all.map(([k]) => k)).toEqual(['cover', 'p1', 'p2', 'p3', 'p4', 'p5'])

		const none = collectTripExportPhotoEntries(data, { ...DEFAULT_TRIP_EXPORT_OPTIONS, photoMode: 'none' })
		expect(none).toEqual([])
	})

	it('produces a self-contained offline HTML document with embedded data URIs only and never leaks server URLs', () => {
		const data = sampleTripData()
		const resolved = new Map<string, string>([
			['cover', 'data:image/jpeg;base64,COVER'],
			['p1', 'data:image/jpeg;base64,PHOTO1'],
		])
		const html = buildTripStandaloneHtml(data, DEFAULT_TRIP_EXPORT_OPTIONS, resolved, 'es', '3 photos could not be embedded.')
		expect(html).toContain('<html lang="es">')
		expect(html).toContain('data:image/jpeg;base64,COVER')
		expect(html).toContain('data:image/jpeg;base64,PHOTO1')
		expect(html).toContain('3 photos could not be embedded.')
		expect(html).not.toContain('/preview/')
		expect(html).not.toContain('<script')

		// Even when no resolved map is supplied (embedPhotosInHtml = false), zero server image URLs appear.
		const noPhotosHtml = buildTripStandaloneHtml(data, { ...DEFAULT_TRIP_EXPORT_OPTIONS, embedPhotosInHtml: false }, undefined, 'es')
		expect(noPhotosHtml).not.toContain('/preview/')
		expect(noPhotosHtml).not.toContain('/ocs/')
	})

	it('renders all booking kinds, expense categories, budget states, legs and loose photos', () => {
		const data = sampleTripData()
		const bookingKinds = ['lodging', 'train', 'car', 'bus', 'ferry', 'activity', 'other'] as const
		data.bookings = bookingKinds.map((kind, idx) => ({
			...data.bookings[0]!,
			id: `bk-${idx}`,
			kind,
			title: `Booking ${kind}`,
			startDate: idx % 2 === 0 ? '2026-07-10' : null,
			startTime: idx % 2 === 0 ? null : '14:00',
			endDate: null,
			endTime: null,
			location: idx === 0 ? 'City Center' : null,
			endLocation: idx === 1 ? 'Station' : null,
			provider: null,
			confirmationCode: null,
			url: null,
			notes: null,
		}))
		const expenseCats = ['transport', 'food', 'activity', 'shopping', 'other'] as const
		data.expenses = expenseCats.map((category, idx) => ({
			...data.expenses[0]!,
			id: `ex-${idx}`,
			category,
			title: `Exp ${category}`,
			amount: 250,
			date: null,
			notes: null,
		}))
		data.distanceEstimated = true
		data.days = [
			{
				date: '2026-07-10',
				stops: [
					data.stops[0]!,
					{
						...data.stops[0]!,
						number: 2,
						stop: { ...data.stops[0]!.stop, id: 's2', name: 'Salzburg', match: null, placeId: null, note: null },
						position: { lat: 47.8095, lon: 13.055 },
						photos: [],
					},
				],
				loose: [makePhoto('loose-1', 's1', '2026-07-10T18:00:00')],
			},
			{
				date: '2026-07-11',
				stops: [
					{
						...data.stops[0]!,
						number: 3,
						stop: { ...data.stops[0]!.stop, id: 's3', name: 'Hallstatt', match: null, placeId: null, note: null },
						position: { lat: 47.5622, lon: 13.6493 },
						photos: [],
					},
				],
				loose: [],
			},
		]
		data.stops = data.days.flatMap((day) => day.stops)
		data.route = {
			distanceM: 250_000,
			segments: [],
			legs: [
				{ fromStopId: 's1', toStopId: 's2', kind: 'road', distanceM: 185_000, durationS: 7200 },
				{ fromStopId: 's2', toStopId: 's3', kind: 'road', distanceM: 72_000, durationS: 4200 },
			],
		}

		const md = buildTripMarkdown(data, DEFAULT_TRIP_EXPORT_OPTIONS)
		expect(md).toContain('Booking ferry')
		expect(md).toContain('Exp shopping')
		expect(md).toContain('Transfer')

		const html = buildTripDossierBodyHtml(data, { ...DEFAULT_TRIP_EXPORT_OPTIONS, photoMode: 'all' })
		expect(html).toContain('tb-pill--danger')
		expect(html).toContain('/preview/loose-1')
		expect(html).toContain('tb-timeline-leg')
		expect(html).toContain('tb-cover-route__svg')
	})

	it('derives cover date range from itinerary days when trip dates are unset, ignoring stray out-of-range EXIF photos inside earlier stops', () => {
		const data = sampleTripData()
		data.trip = {
			...data.trip,
			startDate: null,
			endDate: null,
			photos: [
				makePhoto('p1', 's1', '2026-07-10T09:00:00'),
				makePhoto('p-stray', 's1', '2026-12-29T11:00:34'),
			],
		}
		const stops = stopsOf(data.trip.stops, data.trip.photos, data.places)
		const days = daysWithStops(stops, data.trip.photos, { startDate: null, endDate: null })
		const scenario: TripExportData = { ...data, stops, days }

		expect(dossierDateRange(scenario)).toEqual({ start: '2026-07-10', end: '2026-07-10' })

		const html = buildTripDossierBodyHtml(scenario, DEFAULT_TRIP_EXPORT_OPTIONS)
		expect(html).not.toContain('Dec')
		expect(html).not.toContain('dic')

		// Explicit user-set trip dates are still respected.
		const explicit: TripExportData = {
			...scenario,
			trip: { ...scenario.trip, startDate: '2026-07-09', endDate: '2026-07-15' },
		}
		expect(dossierDateRange(explicit)).toEqual({ start: '2026-07-09', end: '2026-07-15' })
	})

	it('allows 4-photo stop galleries to break between rows while keeping compact 1-photo stops and day openers coherent', () => {
		const data = sampleTripData()
		const day2Stop = {
			...data.stops[0]!,
			number: 2,
			stop: { ...data.stops[0]!.stop, id: 's2', name: 'Salzburg', date: '2026-07-11', position: 0 },
			photos: [makePhoto('p-single', 's2', '2026-07-11T10:00:00')],
		}
		data.days = [
			{ date: '2026-07-10', stops: [data.stops[0]!], loose: [] },
			{ date: '2026-07-11', stops: [day2Stop], loose: [] },
		]
		data.stops = [data.stops[0]!, day2Stop]

		const html = buildTripDossierBodyHtml(data, DEFAULT_TRIP_EXPORT_OPTIONS)
		const doc = new DOMParser().parseFromString(html, 'text/html')

		// Stop 1 (4 shown photos) must NOT be locked with keepTogether, uses a balanced 4:3 row,
		// and keeps its heading glued to the start of its gallery.
		const items = [...doc.querySelectorAll('.tb-tl-item')]
		expect(items).toHaveLength(2)
		expect(items[0]!.classList.contains('tb-tl-item--keep')).toBe(false)
		expect(items[0]!.querySelectorAll('.tb-photo-row--4')).toHaveLength(1)
		expect(items[0]!.querySelector('.tb-tl-entry__head--with-gallery')).not.toBeNull()

		// Stop 2 (1 photo) stays compact and locked together.
		expect(items[1]!.classList.contains('tb-tl-item--keep')).toBe(true)
		expect(items[1]!.querySelector('.tb-tl-single-photo')).not.toBeNull()

		// Day openers wrap day bookings & transfer pills, and Day 2 does NOT force an indiscriminate page break.
		const chapters = [...doc.querySelectorAll('.tb-day-chapter')]
		expect(chapters).toHaveLength(2)
		expect(chapters[0]!.classList.contains('tb-day-chapter--break')).toBe(true)
		expect(chapters[1]!.classList.contains('tb-day-chapter--break')).toBe(false)
		expect(chapters[0]!.querySelector('.tb-day-opener .tb-day-bookings')).not.toBeNull()
		expect(items[0]!.querySelector('.tb-tl-day-tag')?.textContent).toBe('Day 1')
		expect(items[1]!.querySelector('.tb-tl-day-tag')?.textContent).toBe('Day 2')
	})

	it('shows multi-day bookings only on their start day in day headers and assigns lodging to stay nights', () => {
		const data = sampleTripData()
		const day2Stop = {
			...data.stops[0]!,
			number: 2,
			stop: { ...data.stops[0]!.stop, id: 's2', name: 'Cortina', date: '2026-07-11', position: 0 },
			photos: [],
		}
		const day3Stop = {
			...data.stops[0]!,
			number: 3,
			stop: { ...data.stops[0]!.stop, id: 's3', name: 'Ljubljana', date: '2026-07-12', position: 0 },
			photos: [],
		}
		data.days = [
			{ date: '2026-07-10', stops: [data.stops[0]!], loose: [] },
			{ date: '2026-07-11', stops: [day2Stop], loose: [] },
			{ date: '2026-07-12', stops: [day3Stop], loose: [] },
		]
		data.stops = [data.stops[0]!, day2Stop, day3Stop]
		data.bookings = [
			{
				...data.bookings[0]!,
				id: 'car-1',
				kind: 'car',
				title: 'VW Tiguan',
				startDate: '2026-07-10',
				startTime: '10:30',
				endDate: '2026-07-12',
				endTime: '19:00',
				confirmationCode: 'SIXT-1',
			},
			{
				...data.bookings[0]!,
				id: 'hotel-1',
				kind: 'lodging',
				title: 'Hotel Goldener Adler',
				startDate: '2026-07-10',
				startTime: '15:00',
				endDate: '2026-07-11',
				endTime: '11:00',
				confirmationCode: 'BKG-1',
			},
			{
				...data.bookings[0]!,
				id: 'hotel-2',
				kind: 'lodging',
				title: 'Hotel de la Poste',
				startDate: '2026-07-11',
				startTime: '16:00',
				endDate: '2026-07-12',
				endTime: '10:30',
				confirmationCode: 'CDP-2',
			},
		]

		const html = buildTripDossierBodyHtml(data, DEFAULT_TRIP_EXPORT_OPTIONS)
		const doc = new DOMParser().parseFromString(html, 'text/html')

		// Overview table assigns each lodging strictly to its check-in night, not check-out morning.
		const lodgingCells = [...doc.querySelectorAll('.tb-overview-lodging')].map((el) => el.textContent?.trim())
		expect(lodgingCells).toEqual(['Hotel Goldener Adler', 'Hotel de la Poste', '—'])

		// Day headers only show bookings starting on that day (no car or hotel repetition).
		const chapters = [...doc.querySelectorAll('.tb-day-chapter')]
		expect(chapters).toHaveLength(3)
		expect(chapters[0]!.querySelectorAll('.tb-day-booking')).toHaveLength(2)
		expect(chapters[1]!.querySelectorAll('.tb-day-booking')).toHaveLength(1)
		expect(chapters[1]!.querySelector('.tb-day-booking')?.textContent).toContain('Hotel de la Poste')
		expect(chapters[1]!.querySelector('.tb-day-booking')?.textContent).not.toContain('VW Tiguan')
		expect(chapters[2]!.querySelectorAll('.tb-day-booking')).toHaveLength(0)
	})
})
