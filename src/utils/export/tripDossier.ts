/*!
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type {
	BookingKind,
	ChecklistItem,
	ExpenseCategory,
	Place,
	TripBooking,
	TripDetails,
	TripExpense,
	TripPhoto,
	TripRoute,
} from '../../api/types.ts'
import type { TripRange } from '../../models/trip.ts'
import type { StopDay, TripFigures, TripStop } from '../../models/tripStops.ts'

import { n, t } from '../../l10n.ts'
import { tripRange } from '../../models/trip.ts'
import { legBetween, previousStopOfDay, routeLegBetween } from '../../models/tripStops.ts'
import { formatDistance } from '../formatTravel.ts'
import { dayNumber, formatDay, formatTripRange } from '../formatTripDates.ts'
import { googleMapsUrl, openStreetMapUrl } from '../mapLinks.ts'
import { dayHeading, legText, stopTitle, transferLegText } from '../stopLabels.ts'
import {
	buildRouteSilhouetteSvg,
	chunkBalancedRows,
	escapeHtml,
	formatIsoToday,
	isEmbeddedImageUri,
	renderMarkdownHtml,
	safeHref,
	wrapStandaloneHtml,
} from './exportHelpers.ts'

export type TripExportFormat = 'pdf' | 'html' | 'markdown'
export type TripExportPhotoMode = 'highlights' | 'all' | 'none'

export interface TripExportOptions {
	includeSummary: boolean
	includeMap: boolean
	includeBookings: boolean
	includeExpenses: boolean
	includeChecklist: boolean
	includeItinerary: boolean
	photoMode: TripExportPhotoMode
	embedPhotosInHtml: boolean
}

export interface TripExportData {
	trip: TripDetails
	days: StopDay[]
	stops: TripStop[]
	firstDate: string | null
	figures: TripFigures
	distanceEstimated: boolean
	route: TripRoute | null
	places: Place[]
	bookings: TripBooking[]
	expenses: TripExpense[]
	checklist: ChecklistItem[]
	coverPhotoId: string | null
	coverPhotoUrl: string | null
	mapImageDataUrl: string | null
	photoUrlFor: (photoId: string) => string
	generatedAt?: Date
}

export interface TripPhotoSelectionPlan {
	entries: Array<readonly [string, string]>
	totalSelected: number
	cappedCount: number
}

export const HIGHLIGHTS_PER_STOP = 4
export const MAX_EMBEDDED_PHOTOS = 120

/** Tripbook editorial per-day palette: muted coastal & earth tones, distinct on paper and screen. */
const DAY_PALETTE = [
	{ solid: '#0f5c78', soft: '#edf6f9', line: '#9ac5d5' },
	{ solid: '#b8532a', soft: '#fdf2ec', line: '#e5b098' },
	{ solid: '#266b4e', soft: '#edf7f2', line: '#9ecab7' },
	{ solid: '#434d8a', soft: '#f0f2fa', line: '#adb4d6' },
	{ solid: '#8f2d4b', soft: '#faedf1', line: '#d89fb1' },
	{ solid: '#8a681c', soft: '#faf5e8', line: '#d9c48f' },
] as const

export const DEFAULT_TRIP_EXPORT_OPTIONS: TripExportOptions = {
	includeSummary: true,
	includeMap: true,
	includeBookings: true,
	includeExpenses: true,
	includeChecklist: true,
	includeItinerary: true,
	photoMode: 'highlights',
	embedPhotosInHtml: true,
}

function dayColor(index: number) {
	return DAY_PALETTE[index % DAY_PALETTE.length]!
}

function bookingKindLabel(kind: BookingKind): string {
	switch (kind) {
		case 'lodging': return t('tripbook', 'Lodging')
		case 'flight': return t('tripbook', 'Flight')
		case 'train': return t('tripbook', 'Train')
		case 'car': return t('tripbook', 'Car rental')
		case 'bus': return t('tripbook', 'Bus')
		case 'ferry': return t('tripbook', 'Ferry')
		case 'activity': return t('tripbook', 'Activity / ticket')
		default: return t('tripbook', 'Other')
	}
}

function expenseCategoryLabel(category: ExpenseCategory): string {
	switch (category) {
		case 'lodging': return t('tripbook', 'Lodging')
		case 'transport': return t('tripbook', 'Transport')
		case 'food': return t('tripbook', 'Food & drink')
		case 'activity': return t('tripbook', 'Activity')
		case 'shopping': return t('tripbook', 'Shopping')
		default: return t('tripbook', 'Other')
	}
}

function formatMoney(amount: number, currency: string): string {
	try {
		return new Intl.NumberFormat(undefined, {
			style: 'currency',
			currency,
			minimumFractionDigits: 2,
			maximumFractionDigits: 2,
		}).format(amount)
	} catch {
		return `${amount.toFixed(2)} ${currency}`
	}
}

function formatDateTime(date: string | null, time: string | null): string | null {
	if (date !== null && time !== null) {
		return `${date} ${time}`
	}
	return date ?? time
}

function bookingSchedule(booking: TripBooking): string | null {
	const start = formatDateTime(booking.startDate, booking.startTime)
	const end = formatDateTime(booking.endDate, booking.endTime)
	if (start !== null && end !== null) {
		return `${start} → ${end}`
	}
	return start ?? end
}

function bookingLocation(booking: TripBooking): string | null {
	if (booking.location && booking.endLocation) {
		return `${booking.location} → ${booking.endLocation}`
	}
	return booking.location ?? booking.endLocation
}

function formatCoords(lat: number, lon: number): string {
	return `${lat.toFixed(5)}, ${lon.toFixed(5)}`
}

function selectedPhotosForGroup(photos: TripPhoto[], mode: TripExportPhotoMode): { shown: TripPhoto[], hiddenCount: number } {
	if (mode === 'none') {
		return { shown: [], hiddenCount: 0 }
	}
	if (mode === 'all' || photos.length <= HIGHLIGHTS_PER_STOP) {
		return { shown: photos, hiddenCount: 0 }
	}
	return {
		shown: photos.slice(0, HIGHLIGHTS_PER_STOP),
		hiddenCount: photos.length - HIGHLIGHTS_PER_STOP,
	}
}

function figureParts(data: TripExportData): string[] {
	const parts: string[] = []
	if (data.figures.days > 0) {
		parts.push(n('tripbook', '%n day', '%n days', data.figures.days))
	}
	if (data.figures.stops > 0) {
		parts.push(n('tripbook', '%n stop', '%n stops', data.figures.stops))
	}
	if (data.figures.distanceM !== null && data.figures.distanceM >= 500) {
		const distance = formatDistance(data.figures.distanceM)
		parts.push(data.distanceEstimated ? `≈ ${distance}` : distance)
	}
	if (data.figures.photos > 0) {
		parts.push(n('tripbook', '%n photo', '%n photos', data.figures.photos))
	}
	return parts
}

function groupChecklist(items: ChecklistItem[]): Array<{ category: string, items: ChecklistItem[] }> {
	const map = new Map<string, ChecklistItem[]>()
	for (const item of items) {
		const category = item.category.trim() || t('tripbook', 'Other')
		const existing = map.get(category)
		if (existing !== undefined) {
			existing.push(item)
		} else {
			map.set(category, [item])
		}
	}
	return [...map.entries()].map(([category, list]) => ({ category, items: list }))
}

function totalsByCurrency(expenses: TripExpense[]): Array<{ currency: string, amount: number }> {
	const cents = new Map<string, number>()
	for (const expense of expenses) {
		cents.set(expense.currency, (cents.get(expense.currency) ?? 0) + Math.round(expense.amount * 100))
	}
	return [...cents.entries()].map(([currency, value]) => ({ currency, amount: value / 100 }))
}

function placeMapOf(places: Place[]): Map<string, Place> {
	return new Map(places.map((place) => [place.id, place]))
}

function confirmedPlaceOf(stop: TripStop, placesById: Map<string, Place>): Place | null {
	if (stop.stop.match !== 'confirmed' || stop.stop.placeId === null) {
		return null
	}
	return placesById.get(stop.stop.placeId) ?? null
}

function dayHeaderBookingsFor(date: string | null, bookings: TripBooking[]): TripBooking[] {
	if (date === null) {
		return []
	}
	// Show each booking only on its start day (or end day if no start date) so multi-day
	// rentals and overnight hotels are not repeated across every day header.
	return bookings.filter((booking) => (booking.startDate !== null ? booking.startDate === date : booking.endDate === date))
}

function dayBookingTime(date: string, booking: TripBooking): string {
	if (booking.startDate === date) {
		const sameDay = booking.endDate === null || booking.endDate === date
		if (sameDay && booking.startTime && booking.endTime) {
			return `${booking.startTime} → ${booking.endTime}`
		}
		return booking.startTime ?? (sameDay ? (booking.endTime ?? '') : '')
	}
	return booking.endTime ?? ''
}

function dayLodgingName(date: string | null, bookings: TripBooking[]): string | null {
	if (date === null) {
		return null
	}
	const matching = bookings.find((booking) => {
		if (booking.kind !== 'lodging') {
			return false
		}
		const { startDate: start, endDate: end } = booking
		if (start !== null && end !== null && start < end) {
			return date >= start && date < end
		}
		return start === date || end === date
	})
	return matching?.title ?? null
}

function dayExpenseSummary(date: string | null, expenses: TripExpense[]): string | null {
	if (date === null) {
		return null
	}
	const ofDay = expenses.filter((expense) => expense.date === date)
	if (ofDay.length === 0) {
		return null
	}
	return totalsByCurrency(ofDay).map((entry) => formatMoney(entry.amount, entry.currency)).join(' · ')
}

function dayPlacesSummary(day: StopDay): string {
	const seen = new Set<string>()
	const names: string[] = []
	for (const stop of day.stops) {
		const title = stopTitle(stop).trim()
		if (title !== '' && !seen.has(title.toLowerCase())) {
			seen.add(title.toLowerCase())
			names.push(title)
		}
	}
	if (names.length === 0) {
		return '—'
	}
	const visible = names.slice(0, 4)
	return names.length > 4 ? `${visible.join(' · ')} (+${names.length - 4})` : visible.join(' · ')
}

function dayDistanceMeters(day: StopDay, allStops: TripStop[], route: TripRoute | null): number {
	let meters = 0
	for (let idx = 1; idx < day.stops.length; idx++) {
		const prev = day.stops[idx - 1]!
		const curr = day.stops[idx]!
		const leg = legBetween(prev, curr, routeLegBetween(route, prev.stop.id, curr.stop.id))
		if (leg.distanceM !== null) {
			meters += leg.distanceM
		}
	}
	const transferFrom = previousStopOfDay(allStops, day)
	if (transferFrom !== null && day.stops[0] !== undefined) {
		const leg = legBetween(transferFrom, day.stops[0], routeLegBetween(route, transferFrom.stop.id, day.stops[0].stop.id))
		if (leg.distanceM !== null) {
			meters += leg.distanceM
		}
	}
	return meters
}

/**
 * Picks up to 3 distinct highlight photos across different stops of a day for the day's
 * panoramic header mosaic (with each photo's stop title as caption).
 */
function pickDayHighlights(day: StopDay): Array<{ photoId: string, caption: string }> {
	const picks: Array<{ photoId: string, caption: string }> = []
	const usedIds = new Set<string>()
	// First pass: one representative photo from up to 3 distinct stops.
	for (const stop of day.stops) {
		if (picks.length >= 3) {
			break
		}
		const first = stop.photos[0]
		if (first !== undefined && !usedIds.has(first.id)) {
			usedIds.add(first.id)
			picks.push({ photoId: first.id, caption: stopTitle(stop) })
		}
	}
	// Second pass: if fewer than 3 stops had photos, fill up to 3 from remaining stop/loose photos.
	if (picks.length < 3) {
		for (const stop of day.stops) {
			for (const photo of stop.photos.slice(1)) {
				if (picks.length >= 3) {
					break
				}
				if (!usedIds.has(photo.id)) {
					usedIds.add(photo.id)
					picks.push({ photoId: photo.id, caption: stopTitle(stop) })
				}
			}
		}
	}
	if (picks.length < 3) {
		for (const photo of day.loose) {
			if (picks.length >= 3) {
				break
			}
			if (!usedIds.has(photo.id)) {
				usedIds.add(photo.id)
				picks.push({ photoId: photo.id, caption: '' })
			}
		}
	}
	return picks
}

function buildCoverRouteSvg(data: TripExportData): string | null {
	const routeSegments = (data.route?.segments ?? [])
		.map((seg) => seg.coordinates)
		.filter((coords) => coords.length >= 2)
	if (routeSegments.length > 0) {
		return buildRouteSilhouetteSvg(routeSegments, '#0f5c78')
	}
	const stopCoords = data.stops
		.map((stop) => stop.position)
		.filter((pos): pos is NonNullable<typeof pos> => pos !== null)
		.map((pos): readonly [number, number] => [pos.lon, pos.lat])
	if (stopCoords.length >= 2) {
		return buildRouteSilhouetteSvg([stopCoords], '#0f5c78')
	}
	return null
}

function plainTextExcerpt(markdown: string, maxLength = 220): string {
	const cleaned = markdown
		.replace(/\[([^\]]+)\]\([^)]+\)/g, '$1')
		.replace(/[#>*_`~]/g, '')
		.replace(/\s+/g, ' ')
		.trim()
	if (cleaned.length <= maxLength) {
		return cleaned
	}
	return `${cleaned.slice(0, maxLength - 1).trimEnd()}…`
}

/**
 * Computes all candidate image entries for offline HTML embedding plus how many were capped.
 */
export function planTripExportPhotos(
	data: TripExportData,
	options: TripExportOptions,
	maxPhotos = MAX_EMBEDDED_PHOTOS,
): TripPhotoSelectionPlan {
	if (options.photoMode === 'none') {
		return { entries: [], totalSelected: 0, cappedCount: 0 }
	}
	const allEntries = new Map<string, string>()
	if (options.includeSummary && data.coverPhotoUrl !== null) {
		allEntries.set('cover', data.coverPhotoUrl)
	}
	if (options.includeItinerary) {
		for (const day of data.days) {
			for (const highlight of pickDayHighlights(day)) {
				if (!allEntries.has(highlight.photoId)) {
					allEntries.set(highlight.photoId, data.photoUrlFor(highlight.photoId))
				}
			}
			for (const stop of day.stops) {
				const { shown } = selectedPhotosForGroup(stop.photos, options.photoMode)
				for (const photo of shown) {
					if (!allEntries.has(photo.id)) {
						allEntries.set(photo.id, data.photoUrlFor(photo.id))
					}
				}
			}
			const { shown: looseShown } = selectedPhotosForGroup(day.loose, options.photoMode)
			for (const photo of looseShown) {
				if (!allEntries.has(photo.id)) {
					allEntries.set(photo.id, data.photoUrlFor(photo.id))
				}
			}
		}
	}
	const allList = [...allEntries.entries()]
	const entries = allList.slice(0, maxPhotos)
	return {
		entries,
		totalSelected: allList.length,
		cappedCount: Math.max(0, allList.length - entries.length),
	}
}

export function collectTripExportPhotoEntries(
	data: TripExportData,
	options: TripExportOptions,
	maxPhotos = MAX_EMBEDDED_PHOTOS,
): Array<readonly [string, string]> {
	return planTripExportPhotos(data, options, maxPhotos).entries
}

function markdownEscapeCell(value: string): string {
	return value.replace(/\|/g, '\\|').replace(/\r?\n/g, ' ').trim()
}

/**
 * Computes the effective trip date range for the dossier header and Markdown summary.
 * Respects user-set trip dates first; otherwise uses the actual itinerary days in `data.days`
 * so a stray photo with a later EXIF timestamp inside an earlier stop cannot stretch the cover range.
 */
export function dossierDateRange(data: TripExportData): TripRange {
	const itineraryDates = data.days
		.map((day) => day.date)
		.filter((date): date is string => date !== null)
		.sort((a, b) => a.localeCompare(b))
	const fallback = tripRange(data.trip, data.trip.photos, data.trip.stops)
	return {
		start: data.trip.startDate ?? itineraryDates.at(0) ?? fallback.start,
		end: data.trip.endDate ?? itineraryDates.at(-1) ?? fallback.end,
	}
}

/** Builds a clean, portable Markdown trip dossier for Nextcloud Notes, Obsidian or Notion. */
export function buildTripMarkdown(data: TripExportData, options: TripExportOptions): string {
	const lines: string[] = []
	const range = formatTripRange(dossierDateRange(data))
	const placesById = placeMapOf(data.places)

	lines.push(`# ${data.trip.name}`)
	lines.push('')

	if (options.includeSummary) {
		const meta: string[] = []
		if (range) {
			meta.push(`**${range}**`)
		}
		const figs = figureParts(data)
		if (figs.length > 0) {
			meta.push(figs.join(' · '))
		}
		if (meta.length > 0) {
			lines.push(meta.join(' — '))
			lines.push('')
		}
		if (data.trip.notes && data.trip.notes.trim() !== '') {
			lines.push(data.trip.notes.trim())
			lines.push('')
		}
	}

	if (options.includeBookings && data.bookings.length > 0) {
		lines.push(`## ${t('tripbook', 'Bookings')}`)
		lines.push('')
		for (const booking of data.bookings) {
			const headerParts = [`**${booking.title}**`, `(${bookingKindLabel(booking.kind)})`]
			if (booking.confirmationCode) {
				headerParts.push(`— \`${booking.confirmationCode}\``)
			}
			lines.push(`- ${headerParts.join(' ')}`)
			const schedule = bookingSchedule(booking)
			if (schedule) {
				lines.push(`  - ${t('tripbook', 'Schedule')}: ${schedule}`)
			}
			const loc = bookingLocation(booking)
			if (loc) {
				lines.push(`  - ${t('tripbook', 'Location')}: ${loc}`)
			}
			if (booking.provider) {
				lines.push(`  - ${t('tripbook', 'Provider')}: ${booking.provider}`)
			}
			const href = safeHref(booking.url)
			if (href) {
				lines.push(`  - ${t('tripbook', 'Link')}: ${href}`)
			}
			if (booking.notes && booking.notes.trim() !== '') {
				lines.push(`  - ${t('tripbook', 'Notes')}: ${booking.notes.trim().replace(/\r?\n/g, ' ')}`)
			}
		}
		lines.push('')
	}

	if (options.includeExpenses && (data.expenses.length > 0 || (data.trip.budgetAmount !== null && data.trip.budgetAmount > 0 && data.trip.budgetCurrency))) {
		lines.push(`## ${t('tripbook', 'Expenses')}`)
		lines.push('')
		const totals = totalsByCurrency(data.expenses)
		if (data.trip.budgetAmount !== null && data.trip.budgetAmount > 0 && data.trip.budgetCurrency) {
			const spent = totals.find((entry) => entry.currency === data.trip.budgetCurrency)?.amount ?? 0
			lines.push(`- **${t('tripbook', 'Budget')}**: ${formatMoney(spent, data.trip.budgetCurrency)} / ${formatMoney(data.trip.budgetAmount, data.trip.budgetCurrency)}`)
		}
		if (totals.length > 0) {
			lines.push(`- **${t('tripbook', 'Total')}**: ${totals.map((entry) => formatMoney(entry.amount, entry.currency)).join(' · ')}`)
		}
		lines.push('')
		if (data.expenses.length > 0) {
			lines.push(`| ${t('tripbook', 'Date')} | ${t('tripbook', 'Category')} | ${t('tripbook', 'Title')} | ${t('tripbook', 'Amount')} |`)
			lines.push('| --- | --- | --- | ---: |')
			for (const expense of data.expenses) {
				const dateCell = expense.date ?? '—'
				const catCell = markdownEscapeCell(expenseCategoryLabel(expense.category))
				const titleCell = markdownEscapeCell(expense.notes ? `${expense.title} — ${expense.notes}` : expense.title)
				const amountCell = markdownEscapeCell(formatMoney(expense.amount, expense.currency))
				lines.push(`| ${dateCell} | ${catCell} | ${titleCell} | ${amountCell} |`)
			}
			lines.push('')
		}
	}

	if (options.includeChecklist && data.checklist.length > 0) {
		lines.push(`## ${t('tripbook', 'Checklist')}`)
		lines.push('')
		for (const group of groupChecklist(data.checklist)) {
			lines.push(`### ${group.category}`)
			for (const item of group.items) {
				const box = item.checked ? '[x]' : '[ ]'
				const qty = item.quantity > 1 ? ` ×${item.quantity}` : ''
				lines.push(`- ${box} ${item.label}${qty}`)
			}
			lines.push('')
		}
	}

	if (options.includeItinerary && data.days.length > 0) {
		lines.push(`## ${t('tripbook', 'Itinerary')}`)
		lines.push('')
		for (const day of data.days) {
			lines.push(`### ${dayHeading(data.firstDate, day)}`)
			lines.push('')
			const dayNote = day.date !== null ? data.trip.dayNotes?.[day.date] : undefined
			if (dayNote && dayNote.trim() !== '') {
				lines.push(dayNote.trim())
				lines.push('')
			}
			const transferFrom = previousStopOfDay(data.stops, day)
			if (transferFrom !== null && day.stops[0] !== undefined) {
				const leg = legBetween(transferFrom, day.stops[0], routeLegBetween(data.route, transferFrom.stop.id, day.stops[0].stop.id))
				const text = transferLegText(leg)
				if (text !== null) {
					lines.push(`*${text}*`)
					lines.push('')
				}
			}
			for (let idx = 0; idx < day.stops.length; idx++) {
				const stop = day.stops[idx]!
				if (idx > 0) {
					const prev = day.stops[idx - 1]!
					const leg = legBetween(prev, stop, routeLegBetween(data.route, prev.stop.id, stop.stop.id))
					const text = legText(leg)
					if (text !== null) {
						lines.push(`> ${text}`)
						lines.push('')
					}
				}
				const title = stopTitle(stop)
				const place = confirmedPlaceOf(stop, placesById)
				lines.push(`#### ${stop.number}. ${title}`)
				const metaBits: string[] = []
				if (place?.locationText) {
					metaBits.push(place.locationText)
				}
				if (stop.position !== null) {
					const coords = formatCoords(stop.position.lat, stop.position.lon)
					const osm = openStreetMapUrl(stop.position.lat, stop.position.lon)
					const gmaps = googleMapsUrl(stop.position.lat, stop.position.lon)
					metaBits.push(`${coords} ([OpenStreetMap](${osm}) · [Google Maps](${gmaps}))`)
				}
				if (stop.photos.length > 0) {
					metaBits.push(n('tripbook', '%n photo', '%n photos', stop.photos.length))
				}
				if (metaBits.length > 0) {
					lines.push(metaBits.join(' · '))
				}
				if (stop.stop.note && stop.stop.note.trim() !== '') {
					lines.push('')
					lines.push(stop.stop.note.trim())
				}
				lines.push('')
			}
		}
	}

	lines.push('---')
	lines.push(`*${t('tripbook', 'Exported from Tripbook on {date}', { date: formatIsoToday(data.generatedAt) })}*`)
	return `${lines.join('\n').trim()}\n`
}

function resolvePhotoSrc(
	key: string,
	fallbackUrl: string,
	resolved?: ReadonlyMap<string, string>,
	offlineOnly = false,
): string | null {
	if (offlineOnly) {
		const embedded = resolved?.get(key)
		return isEmbeddedImageUri(embedded) ? embedded : null
	}
	const embedded = resolved?.get(key)
	return embedded ?? fallbackUrl
}

function renderStopGalleryHtml(
	photos: TripPhoto[],
	hiddenCount: number,
	data: TripExportData,
	resolved?: ReadonlyMap<string, string>,
	offlineOnly = false,
): { html: string, renderedCount: number, singleSrc: string | null } {
	const sources: string[] = []
	for (const photo of photos) {
		const src = resolvePhotoSrc(photo.id, data.photoUrlFor(photo.id), resolved, offlineOnly)
		if (src !== null) {
			sources.push(src)
		}
	}
	const totalOmitted = hiddenCount + (photos.length - sources.length)
	const moreNote = totalOmitted > 0
		? `<p class="tb-photos__more">${escapeHtml(n('tripbook', '+%n more photo', '+%n more photos', totalOmitted))}</p>`
		: ''
	if (sources.length === 0) {
		return { html: moreNote, renderedCount: 0, singleSrc: null }
	}
	// Single-photo stops are rendered as a 4:3 feature photo beside the stop text (no wasted strip).
	if (sources.length === 1) {
		return { html: moreNote, renderedCount: 1, singleSrc: sources[0]! }
	}
	if (sources.length === 2) {
		const imgs = sources.map((src) => `<img src="${escapeHtml(src)}" alt="" loading="eager">`).join('')
		return {
			html: `<div class="tb-stop-gallery tb-stop-gallery--2">${imgs}</div>${moreNote}`,
			renderedCount: 2,
			singleSrc: null,
		}
	}
	if (sources.length === 3) {
		const imgs = sources.map((src) => `<img src="${escapeHtml(src)}" alt="" loading="eager">`).join('')
		return {
			html: `<div class="tb-stop-gallery tb-stop-gallery--3">${imgs}</div>${moreNote}`,
			renderedCount: 3,
			singleSrc: null,
		}
	}
	// 4+ photos: balanced 4-up / 3-up / 2-up 4:3 rows that flow cleanly across pages.
	const rows = chunkBalancedRows(sources, 4)
	const rowHtml = rows.map((row) => {
		const countClass = `tb-photo-row--${Math.min(4, Math.max(1, row.length))}`
		const imgs = row.map((src) => `<img src="${escapeHtml(src)}" alt="" loading="eager">`).join('')
		return `<div class="tb-photo-row ${countClass}">${imgs}</div>`
	}).join('')
	return {
		html: `<div class="tb-photo-rows">${rowHtml}</div>${moreNote}`,
		renderedCount: sources.length,
		singleSrc: null,
	}
}

/**
 * Builds the magazine-grade editorial HTML of a trip dossier, shared by both
 * browser print-to-PDF and standalone offline `.html` exports.
 */
export function buildTripDossierBodyHtml(
	data: TripExportData,
	options: TripExportOptions,
	resolvedPhotos?: ReadonlyMap<string, string>,
	offlineOnly = false,
	omittedImagesNote?: string | null,
): string {
	const parts: string[] = ['<article class="tb-dossier tb-dossier--trip">']
	const range = formatTripRange(dossierDateRange(data))
	const placesById = placeMapOf(data.places)
	const expenseTotals = totalsByCurrency(data.expenses)
	const coverSrc = options.includeSummary && options.photoMode !== 'none' && data.coverPhotoUrl !== null
		? resolvePhotoSrc('cover', data.coverPhotoUrl, resolvedPhotos, offlineOnly)
		: null

	// =========================================================================
	// PAGE 1: TRIPBOOK EDITORIAL SPLIT COVER (FULL-BLEED HERO PHOTO + CLEAN BASE)
	// =========================================================================
	if (options.includeSummary) {
		const coverClass = coverSrc !== null ? 'tb-cover' : 'tb-cover tb-cover--no-photo'
		parts.push(`<section class="${coverClass}">`)

		// Upper editorial hero bleed (generous height, title & dates integrated with AAA contrast)
		parts.push('<div class="tb-cover__hero">')
		if (coverSrc !== null) {
			parts.push(`<img class="tb-cover__photo" src="${escapeHtml(coverSrc)}" alt="${escapeHtml(data.trip.name)}" loading="eager">`)
		}
		parts.push('<div class="tb-cover__scrim"></div>')
		parts.push('<div class="tb-cover__hero-inner">')
		parts.push('<header class="tb-cover__masthead">')
		parts.push('<div class="tb-cover__brand-group">')
		parts.push('<span class="tb-cover__brand">Tripbook</span>')
		parts.push(`<span class="tb-cover__doc-label">${escapeHtml(t('tripbook', 'Trip dossier'))}</span>`)
		parts.push('</div>')
		if (range) {
			parts.push(`<span class="tb-cover__dates">${escapeHtml(range)}</span>`)
		}
		parts.push('</header>')

		parts.push('<div class="tb-cover__headline">')
		parts.push(`<h1 class="tb-cover__title">${escapeHtml(data.trip.name)}</h1>`)
		if (data.trip.notes && data.trip.notes.trim() !== '') {
			parts.push(`<p class="tb-cover__lead">${escapeHtml(plainTextExcerpt(data.trip.notes, 240))}</p>`)
		}
		parts.push('</div>')
		parts.push('</div>')
		parts.push('</div>')

		// Lower clean paper editorial base aligned with the 14mm page grid
		parts.push('<div class="tb-cover__base">')

		const coverMetrics: Array<{ value: string, label: string }> = []
		if (data.figures.days > 0) {
			coverMetrics.push({ value: String(data.figures.days), label: n('tripbook', 'Day', 'Days', data.figures.days) })
		}
		if (data.figures.stops > 0) {
			coverMetrics.push({ value: String(data.figures.stops), label: n('tripbook', 'Stop', 'Stops', data.figures.stops) })
		}
		if (data.figures.distanceM !== null && data.figures.distanceM >= 500) {
			const dist = formatDistance(data.figures.distanceM)
			coverMetrics.push({ value: data.distanceEstimated ? `≈ ${dist}` : dist, label: t('tripbook', 'Distance') })
		}
		if (data.figures.photos > 0) {
			coverMetrics.push({ value: String(data.figures.photos), label: n('tripbook', 'Photo', 'Photos', data.figures.photos) })
		}
		if (options.includeExpenses && expenseTotals.length > 0) {
			coverMetrics.push({
				value: formatMoney(expenseTotals[0]!.amount, expenseTotals[0]!.currency),
				label: t('tripbook', 'Expenses'),
			})
		}
		if (coverMetrics.length > 0) {
			parts.push('<div class="tb-cover__metrics">')
			for (const metric of coverMetrics) {
				parts.push(
					'<div class="tb-cover-metric">'
					+ `<span class="tb-cover-metric__value">${escapeHtml(metric.value)}</span>`
					+ `<span class="tb-cover-metric__label">${escapeHtml(metric.label)}</span>`
					+ '</div>',
				)
			}
			parts.push('</div>')
		}

		// Clean editorial itinerary index & minimalist SVG route silhouette (no heavy boxes)
		const routeSvg = buildCoverRouteSvg(data)
		const previewDays = data.days.slice(0, 5)
		if (previewDays.length > 0 || routeSvg !== null) {
			parts.push(`<div class="tb-cover__summary-row${routeSvg === null ? ' tb-cover__summary-row--no-svg' : ''}">`)
			if (previewDays.length > 0) {
				parts.push('<div class="tb-cover__index">')
				parts.push(`<div class="tb-cover__index-label">${escapeHtml(t('tripbook', 'Itinerary'))}</div>`)
				parts.push('<ul class="tb-cover__stages">')
				for (let idx = 0; idx < previewDays.length; idx++) {
					const day = previewDays[idx]!
					const color = dayColor(idx)
					const num = day.date !== null && data.firstDate !== null ? dayNumber(data.firstDate, day.date) : idx + 1
					const dateStr = day.date !== null ? formatDay(day.date) : t('tripbook', 'Undated')
					const placesStr = dayPlacesSummary(day)
					parts.push(
						'<li class="tb-cover__stage">'
						+ `<span class="tb-dot" style="background: ${color.solid}"></span>`
						+ `<span class="tb-cover__stage-day">${escapeHtml(t('tripbook', 'Day {number}', { number: num }))}</span>`
						+ `<span class="tb-cover__stage-date">${escapeHtml(dateStr)}</span>`
						+ `<span class="tb-cover__stage-places">${escapeHtml(placesStr)}</span>`
						+ '</li>',
					)
				}
				if (data.days.length > previewDays.length) {
					parts.push(`<li class="tb-cover__stage tb-cover__stage--more">+${data.days.length - previewDays.length} ${escapeHtml(n('tripbook', 'Day', 'Days', data.days.length - previewDays.length).toLowerCase())}</li>`)
				}
				parts.push('</ul></div>')
			}
			if (routeSvg !== null) {
				parts.push('<div class="tb-cover-route">')
				parts.push(`<span class="tb-cover-route__label">${escapeHtml(t('tripbook', 'Route summary'))}</span>`)
				parts.push(routeSvg)
				parts.push('</div>')
			}
			parts.push('</div>')
		}

		parts.push(`<div class="tb-cover__colophon"><span>${escapeHtml(t('tripbook', 'Exported from Tripbook on {date}', { date: formatIsoToday(data.generatedAt) }))}</span></div>`)
		parts.push('</div>')
		parts.push('</section>')
	} else {
		// Minimal compact header if user explicitly unchecked "Cover, summary & trip notes"
		parts.push('<div class="tb-page-body">')
		parts.push('<header class="tb-hero">')
		parts.push(`<p class="tb-hero__eyebrow">${escapeHtml(t('tripbook', 'Trip dossier'))}</p>`)
		parts.push(`<h1 class="tb-hero__title">${escapeHtml(data.trip.name)}</h1>`)
		if (range) {
			parts.push(`<p class="tb-hero__subtitle">${escapeHtml(range)}</p>`)
		}
		parts.push('</header>')
		parts.push('</div>')
	}

	// =========================================================================
	// PAGE 2+: EXECUTIVE OVERVIEW (ROUTE MAP + AT-A-GLANCE + BOOKINGS + EXPENSES + CHECKLIST)
	// =========================================================================
	const mapSrc = options.includeMap && data.mapImageDataUrl !== null
		? (offlineOnly ? (isEmbeddedImageUri(data.mapImageDataUrl) ? data.mapImageDataUrl : null) : data.mapImageDataUrl)
		: null
	const hasBudget = data.trip.budgetAmount !== null && data.trip.budgetAmount > 0 && data.trip.budgetCurrency !== null
	const showExpenses = options.includeExpenses && (data.expenses.length > 0 || hasBudget)
	const showBookings = options.includeBookings && data.bookings.length > 0
	const showChecklist = options.includeChecklist && data.checklist.length > 0
	const showOverviewTable = options.includeSummary && data.days.length > 0
	const showLongNotes = options.includeSummary && data.trip.notes !== null && data.trip.notes.trim().length > 220
	const hasOverviewPage = mapSrc !== null || showOverviewTable || showBookings || showExpenses || showChecklist || showLongNotes

	if (hasOverviewPage) {
		parts.push('<div class="tb-page-body tb-overview">')

		// Large Route Map (even taller when Page 2 only holds the map & at-a-glance summary)
		if (mapSrc !== null) {
			const mapBoxClass = showBookings || showExpenses || showChecklist
				? 'tb-map-box tb-map-box--large'
				: 'tb-map-box tb-map-box--hero'
			parts.push('<section class="tb-section tb-section--first">')
			parts.push('<div class="tb-section__bar">')
			parts.push(`<h2 class="tb-section__heading">${escapeHtml(t('tripbook', 'Route summary'))}</h2>`)
			if (data.figures.distanceM !== null && data.figures.distanceM >= 500) {
				const dist = formatDistance(data.figures.distanceM)
				const label = data.distanceEstimated ? `≈ ${dist}` : dist
				parts.push(`<span class="tb-pill tb-pill--soft">${escapeHtml(t('tripbook', 'Distance'))}: ${escapeHtml(label)}</span>`)
			}
			parts.push('</div>')
			parts.push(`<div class="${mapBoxClass}"><img src="${escapeHtml(mapSrc)}" alt="${escapeHtml(data.trip.name)}"></div>`)
			if (data.days.length >= 2) {
				parts.push('<div class="tb-map-legend">')
				for (let idx = 0; idx < data.days.length; idx++) {
					const day = data.days[idx]!
					const color = dayColor(idx)
					const num = day.date !== null && data.firstDate !== null ? dayNumber(data.firstDate, day.date) : idx + 1
					const dayDistM = dayDistanceMeters(day, data.stops, data.route)
					const distStr = dayDistM >= 500 ? ` · ${formatDistance(dayDistM)}` : ''
					parts.push(
						`<span class="tb-map-legend__item"><span class="tb-dot" style="background: ${color.solid}"></span>`
						+ `${escapeHtml(t('tripbook', 'Day {number}', { number: num }))}${escapeHtml(distStr)}</span>`,
					)
				}
				parts.push('</div>')
			}
			parts.push('</section>')
		}

		// Clean "At a glance" table
		if (showOverviewTable) {
			const hasAnyLodging = showBookings && data.days.some((d) => dayLodgingName(d.date, data.bookings) !== null)
			const hasAnyDayExpenses = showExpenses && data.days.some((d) => dayExpenseSummary(d.date, data.expenses) !== null)
			const dayDistances = data.days.map((d) => dayDistanceMeters(d, data.stops, data.route))
			const hasAnyDistance = dayDistances.some((m) => m >= 500)
			parts.push('<section class="tb-section">')
			parts.push(`<h2 class="tb-section__heading">${escapeHtml(t('tripbook', 'At a glance'))}</h2>`)
			parts.push('<table class="tb-overview-table">')
			parts.push(
				`<thead><tr><th>${escapeHtml(n('tripbook', 'Day', 'Days', 1))}</th>`
				+ `<th>${escapeHtml(t('tripbook', 'Date'))}</th>`
				+ `<th>${escapeHtml(t('tripbook', 'Places'))}</th>`
				+ (hasAnyLodging ? `<th>${escapeHtml(t('tripbook', 'Lodging'))}</th>` : '')
				+ `<th class="tb-num">${escapeHtml(n('tripbook', 'Stop', 'Stops', 2))}</th>`
				+ (hasAnyDistance ? `<th class="tb-num">${escapeHtml(t('tripbook', 'Distance'))}</th>` : '')
				+ `<th class="tb-num">${escapeHtml(n('tripbook', 'Photo', 'Photos', 2))}</th>`
				+ (hasAnyDayExpenses ? `<th class="tb-num">${escapeHtml(t('tripbook', 'Expenses'))}</th>` : '')
				+ '</tr></thead><tbody>',
			)
			for (let idx = 0; idx < data.days.length; idx++) {
				const day = data.days[idx]!
				const color = dayColor(idx)
				const num = day.date !== null && data.firstDate !== null ? dayNumber(data.firstDate, day.date) : idx + 1
				const dateStr = day.date !== null ? formatDay(day.date) : t('tripbook', 'Undated')
				const placesStr = dayPlacesSummary(day)
				const photoCount = day.stops.reduce((sum, s) => sum + s.photos.length, 0) + day.loose.length
				const distM = dayDistances[idx] ?? 0
				const distStr = distM >= 500 ? formatDistance(distM) : '—'
				const lodging = hasAnyLodging ? (dayLodgingName(day.date, data.bookings) ?? '—') : ''
				const cost = hasAnyDayExpenses ? (dayExpenseSummary(day.date, data.expenses) ?? '—') : ''
				parts.push(
					`<tr><td><span class="tb-day-chip" style="background: ${color.soft}; color: ${color.solid}; border-color: ${color.line}">${String(num).padStart(2, '0')}</span></td>`
					+ `<td class="tb-nowrap">${escapeHtml(dateStr)}</td>`
					+ `<td class="tb-overview-places">${escapeHtml(placesStr)}</td>`
					+ (hasAnyLodging ? `<td class="tb-overview-lodging">${escapeHtml(lodging)}</td>` : '')
					+ `<td class="tb-num">${day.stops.length}</td>`
					+ (hasAnyDistance ? `<td class="tb-num">${escapeHtml(distStr)}</td>` : '')
					+ `<td class="tb-num">${photoCount}</td>`
					+ (hasAnyDayExpenses ? `<td class="tb-num tb-overview-cost">${escapeHtml(cost)}</td>` : '')
					+ '</tr>',
				)
			}
			parts.push('</tbody></table>')
			parts.push('</section>')
		}

		// Full Trip Notes (when long enough to warrant full Markdown rendering)
		if (showLongNotes && data.trip.notes) {
			parts.push('<section class="tb-section">')
			parts.push(`<h2 class="tb-section__heading">${escapeHtml(t('tripbook', 'Trip notes'))}</h2>`)
			parts.push(`<div class="tb-callout tb-md">${renderMarkdownHtml(data.trip.notes)}</div>`)
			parts.push('</section>')
		}

		// Bookings & lodging (clean editorial list without heavy web boxes)
		if (showBookings) {
			parts.push('<section class="tb-section">')
			parts.push(`<h2 class="tb-section__heading">${escapeHtml(t('tripbook', 'Bookings'))}</h2>`)
			parts.push('<div class="tb-booking-list">')
			for (const booking of data.bookings) {
				const schedule = bookingSchedule(booking)
				const loc = bookingLocation(booking)
				parts.push('<div class="tb-booking-row">')
				parts.push('<div class="tb-booking-row__main">')
				parts.push(`<span class="tb-booking-row__kind">${escapeHtml(bookingKindLabel(booking.kind))}</span>`)
				parts.push('<div class="tb-booking-row__info">')
				parts.push(`<div class="tb-card__title">${escapeHtml(booking.title)}</div>`)
				const metaBits: string[] = []
				if (loc) {
					metaBits.push(escapeHtml(loc))
				}
				if (booking.provider) {
					metaBits.push(escapeHtml(booking.provider))
				}
				const href = safeHref(booking.url)
				if (href) {
					metaBits.push(`<a href="${escapeHtml(href)}" target="_blank" rel="noopener noreferrer">${escapeHtml(t('tripbook', 'Booking link'))}</a>`)
				}
				if (metaBits.length > 0) {
					parts.push(`<div class="tb-card__meta">${metaBits.join(' · ')}</div>`)
				}
				if (booking.notes && booking.notes.trim() !== '') {
					parts.push(`<div class="tb-stop__note tb-md">${renderMarkdownHtml(booking.notes)}</div>`)
				}
				parts.push('</div></div>')
				parts.push('<div class="tb-booking-row__aside">')
				if (schedule) {
					parts.push(`<span class="tb-booking-card__dates">${escapeHtml(schedule)}</span>`)
				}
				if (booking.confirmationCode) {
					parts.push(`<span class="tb-code">${escapeHtml(booking.confirmationCode)}</span>`)
				}
				parts.push('</div></div>')
			}
			parts.push('</div>')
			parts.push('</section>')
		}

		// Expenses & Budget
		if (showExpenses) {
			parts.push('<section class="tb-section">')
			parts.push(`<h2 class="tb-section__heading">${escapeHtml(t('tripbook', 'Expenses'))}</h2>`)
			parts.push('<div class="tb-kpi-row">')
			let budgetRatio: number | null = null
			if (hasBudget && data.trip.budgetCurrency !== null && data.trip.budgetAmount !== null) {
				const spent = expenseTotals.find((entry) => entry.currency === data.trip.budgetCurrency)?.amount ?? 0
				budgetRatio = spent / data.trip.budgetAmount
				const tone = budgetRatio > 1 ? 'tb-pill--danger' : (budgetRatio >= 0.8 ? 'tb-pill--warn' : 'tb-pill--ok')
				parts.push(`<span class="tb-pill ${tone}">${escapeHtml(t('tripbook', 'Budget'))}: ${escapeHtml(formatMoney(spent, data.trip.budgetCurrency))} / ${escapeHtml(formatMoney(data.trip.budgetAmount, data.trip.budgetCurrency))}</span>`)
			}
			for (const total of expenseTotals) {
				parts.push(`<span class="tb-pill tb-pill--accent">${escapeHtml(t('tripbook', 'Total'))}: ${escapeHtml(formatMoney(total.amount, total.currency))}</span>`)
			}
			parts.push('</div>')
			if (budgetRatio !== null) {
				const pct = Math.min(100, Math.max(0, Math.round(budgetRatio * 100)))
				const fillClass = budgetRatio > 1 ? ' tb-budget-bar__fill--danger' : (budgetRatio >= 0.8 ? ' tb-budget-bar__fill--warn' : '')
				parts.push(`<div class="tb-budget-bar"><div class="tb-budget-bar__fill${fillClass}" style="width: ${pct}%"></div></div>`)
			}
			if (data.expenses.length > 0) {
				parts.push('<table class="tb-table">')
				parts.push(`<thead><tr><th>${escapeHtml(t('tripbook', 'Date'))}</th><th>${escapeHtml(t('tripbook', 'Category'))}</th><th>${escapeHtml(t('tripbook', 'Title'))}</th><th class="tb-num">${escapeHtml(t('tripbook', 'Amount'))}</th></tr></thead>`)
				parts.push('<tbody>')
				for (const expense of data.expenses) {
					const noteHtml = expense.notes && expense.notes.trim() !== ''
						? `<div class="tb-card__meta">${escapeHtml(expense.notes.trim())}</div>`
						: ''
					parts.push(
						`<tr><td>${escapeHtml(expense.date ?? '—')}</td>`
						+ `<td>${escapeHtml(expenseCategoryLabel(expense.category))}</td>`
						+ `<td>${escapeHtml(expense.title)}${noteHtml}</td>`
						+ `<td class="tb-num">${escapeHtml(formatMoney(expense.amount, expense.currency))}</td></tr>`,
					)
				}
				parts.push('</tbody></table>')
			}
			parts.push('</section>')
		}

		// Checklist
		if (showChecklist) {
			const doneCount = data.checklist.filter((item) => item.checked).length
			parts.push('<section class="tb-section">')
			parts.push(`<h2 class="tb-section__heading">${escapeHtml(t('tripbook', 'Checklist'))} (${doneCount}/${data.checklist.length})</h2>`)
			parts.push('<div class="tb-checklist-grid">')
			for (const group of groupChecklist(data.checklist)) {
				parts.push('<div class="tb-checklist-group">')
				parts.push(`<h3 class="tb-checklist-group__title">${escapeHtml(group.category)}</h3>`)
				parts.push('<ul class="tb-checklist-items">')
				for (const item of group.items) {
					const qty = item.quantity > 1 ? ` ×${item.quantity}` : ''
					const boxClass = item.checked ? 'tb-check-box tb-check-box--done' : 'tb-check-box'
					const itemClass = item.checked ? 'tb-checklist-item tb-checklist-item--checked' : 'tb-checklist-item'
					parts.push(
						`<li class="${itemClass}">`
						+ `<span class="${boxClass}" aria-hidden="true">${item.checked ? '✓' : ''}</span>`
						+ `<span class="tb-check-text">${escapeHtml(item.label + qty)}</span>`
						+ '</li>',
					)
				}
				parts.push('</ul></div>')
			}
			parts.push('</div>')
			parts.push('</section>')
		}

		parts.push('</div>')
	}

	// =========================================================================
	// PAGES 3+: DAY-BY-DAY EDITORIAL ITINERARY (PANORAMIC STRIP + VERTICAL TIMELINE)
	// =========================================================================
	if (options.includeItinerary && data.days.length > 0) {
		parts.push('<div class="tb-page-body tb-itinerary">')
		for (let dayIdx = 0; dayIdx < data.days.length; dayIdx++) {
			const day = data.days[dayIdx]!
			const color = dayColor(dayIdx)
			const num = day.date !== null && data.firstDate !== null ? dayNumber(data.firstDate, day.date) : dayIdx + 1
			const dateStr = day.date !== null ? formatDay(day.date) : ''
			const titleText = day.date !== null && data.firstDate !== null
				? t('tripbook', 'Day {number}', { number: num })
				: t('tripbook', 'Undated')
			const dayPhotoCount = day.stops.reduce((sum, s) => sum + s.photos.length, 0) + day.loose.length
			const dayDistM = dayDistanceMeters(day, data.stops, data.route)

			// Only force a clean page break between the Executive Overview and Day 1 when
			// the overview has substantial content (map, bookings, expenses, checklist or notes);
			// if it's only a tiny 1-7 day summary table, flow Day 1 right below so Page 2 stays balanced.
			const substantialOverview = mapSrc !== null
				|| showBookings
				|| showExpenses
				|| showChecklist
				|| showLongNotes
				|| data.days.length >= 8
			const startFreshPage = dayIdx === 0 && substantialOverview

			parts.push(
				`<section class="tb-day-chapter${startFreshPage ? ' tb-day-chapter--break' : ''}" `
				+ `style="--day-accent: ${color.solid}; --day-soft: ${color.soft}; --day-line: ${color.line}">`,
			)

			// Keep Day Header + Editorial Photo Gallery + Day Bookings + Arrival Transfer
			// grouped together in `.tb-day-opener` (break-inside: avoid; break-after: avoid)
			// so a day never starts orphaned at the bottom of the previous day's page without
			// its first stop, while avoiding indiscriminate forced page breaks.
			parts.push('<div class="tb-day-opener">')
			const paddedNum = String(num).padStart(2, '0')
			parts.push('<header class="tb-day-banner">')
			parts.push('<div class="tb-day-banner__left">')
			parts.push(`<span class="tb-day-numeral">${escapeHtml(paddedNum)}</span>`)
			parts.push('<div class="tb-day-banner__titles">')
			if (dateStr) {
				parts.push(`<span class="tb-day-banner__date">${escapeHtml(dateStr)}</span>`)
			}
			parts.push(`<h2 class="tb-day-banner__title">${escapeHtml(titleText)}</h2>`)
			parts.push('</div></div>')

			const dayStats: string[] = []
			if (day.stops.length > 0) {
				dayStats.push(n('tripbook', '%n stop', '%n stops', day.stops.length))
			}
			if (dayDistM >= 500) {
				dayStats.push(formatDistance(dayDistM))
			}
			if (dayPhotoCount > 0) {
				dayStats.push(n('tripbook', '%n photo', '%n photos', dayPhotoCount))
			}
			if (dayStats.length > 0) {
				parts.push(`<div class="tb-day-banner__stats">${escapeHtml(dayStats.join(' · '))}</div>`)
			}
			parts.push('</header>')
			parts.push('<div class="tb-day-rule"><span class="tb-day-rule__accent"></span></div>')

			// Editorial Day Highlight Gallery (16:9 hero + stacked 16:9 secondary tiles — never narrow strips)
			if (options.photoMode !== 'none') {
				const highlights = pickDayHighlights(day)
					.map((item) => ({
						src: resolvePhotoSrc(item.photoId, data.photoUrlFor(item.photoId), resolvedPhotos, offlineOnly),
						caption: item.caption,
					}))
					.filter((item): item is { src: string, caption: string } => item.src !== null)
				if (highlights.length > 0) {
					const mosaicCls = `tb-day-mosaic tb-day-mosaic--${Math.min(3, highlights.length)}`
					parts.push(`<div class="${mosaicCls}">`)
					for (const item of highlights) {
						parts.push('<figure class="tb-day-mosaic__tile">')
						parts.push(`<img src="${escapeHtml(item.src)}" alt="${escapeHtml(item.caption)}" loading="eager">`)
						if (item.caption) {
							parts.push(`<figcaption class="tb-day-mosaic__cap">${escapeHtml(item.caption)}</figcaption>`)
						}
						parts.push('</figure>')
					}
					parts.push('</div>')
				}
			}

			// Compact start-day Bookings reminder (full details already live in the Bookings overview)
			if (showBookings && day.date !== null) {
				const matchingBookings = dayHeaderBookingsFor(day.date, data.bookings)
				if (matchingBookings.length > 0) {
					parts.push('<div class="tb-day-bookings">')
					for (const booking of matchingBookings) {
						const timeText = dayBookingTime(day.date, booking)
						parts.push('<div class="tb-day-booking">')
						parts.push('<div class="tb-day-booking__main">')
						parts.push(`<span class="tb-day-booking__kind">${escapeHtml(bookingKindLabel(booking.kind))}</span>`)
						parts.push(`<span class="tb-day-booking__title">${escapeHtml(booking.title)}</span>`)
						if (timeText !== '') {
							parts.push(`<span class="tb-day-booking__meta">${escapeHtml(timeText)}</span>`)
						}
						parts.push('</div>')
						if (booking.confirmationCode) {
							parts.push(`<span class="tb-code tb-day-booking__code">${escapeHtml(booking.confirmationCode)}</span>`)
						}
						parts.push('</div>')
					}
					parts.push('</div>')
				}
			}

			// Inter-day arrival transfer pill (also part of the opening sequence)
			const transferFrom = previousStopOfDay(data.stops, day)
			if (transferFrom !== null && day.stops[0] !== undefined) {
				const leg = legBetween(transferFrom, day.stops[0], routeLegBetween(data.route, transferFrom.stop.id, day.stops[0].stop.id))
				const text = transferLegText(leg)
				if (text !== null) {
					parts.push(`<p class="tb-transfer-pill">${escapeHtml(text)}</p>`)
				}
			}
			parts.push('</div>')

			// Vertical Route Timeline with open editorial stop entries & proportional photo layouts
			if (day.stops.length > 0) {
				parts.push('<div class="tb-timeline">')
				for (let idx = 0; idx < day.stops.length; idx++) {
					const stop = day.stops[idx]!
					if (idx > 0) {
						const prev = day.stops[idx - 1]!
						const leg = legBetween(prev, stop, routeLegBetween(data.route, prev.stop.id, stop.stop.id))
						const text = legText(leg)
						if (text !== null) {
							parts.push(`<div class="tb-timeline-leg"><span class="tb-timeline-leg__dot"></span><span class="tb-timeline-leg__text">${escapeHtml(text)}</span></div>`)
						}
					}

					const place = confirmedPlaceOf(stop, placesById)
					const { shown: stopShown, hiddenCount: stopHidden } = selectedPhotosForGroup(stop.photos, options.photoMode)
					const gallery = renderStopGalleryHtml(stopShown, stopHidden, data, resolvedPhotos, offlineOnly)
					// Only keep compact 0–1 photo stops locked together as a single block;
					// stops with multi-photo galleries keep their heading glued to the first row
					// while allowing subsequent rows to continue naturally across pages.
					const keepTogether = gallery.renderedCount <= 1
					const isSinglePhoto = gallery.singleSrc !== null

					parts.push(`<div class="tb-tl-item${keepTogether ? ' tb-tl-item--keep' : ''}">`)
					parts.push('<div class="tb-tl-rail">')
					parts.push(`<span class="tb-tl-num">${stop.number}</span>`)
					parts.push('</div>')

					parts.push(`<div class="tb-tl-entry${keepTogether ? ' tb-tl-entry--keep' : ''}">`)
					parts.push(`<div class="tb-tl-entry__head${isSinglePhoto ? ' tb-tl-entry__head--split' : ''}${gallery.renderedCount >= 2 ? ' tb-tl-entry__head--with-gallery' : ''}">`)
					parts.push('<div class="tb-tl-info">')
					parts.push('<div class="tb-tl-title-row">')
					parts.push(`<h3 class="tb-tl-title">${escapeHtml(stopTitle(stop))}</h3>`)
					const hasPhotoCount = stop.photos.length > 0 && options.photoMode !== 'none'
					const showDayTag = data.days.length >= 2
					if (hasPhotoCount || showDayTag) {
						parts.push('<div class="tb-tl-title-aside">')
						if (showDayTag) {
							parts.push(`<span class="tb-tl-day-tag">${escapeHtml(titleText)}</span>`)
						}
						if (hasPhotoCount) {
							parts.push(`<span class="tb-tl-photocount">${escapeHtml(n('tripbook', '%n photo', '%n photos', stop.photos.length))}</span>`)
						}
						parts.push('</div>')
					}
					parts.push('</div>')

					const metaRows: string[] = []
					if (place?.locationText) {
						metaRows.push(`<span>${escapeHtml(place.locationText)}</span>`)
					}
					if (stop.position !== null) {
						const coords = formatCoords(stop.position.lat, stop.position.lon)
						const osm = openStreetMapUrl(stop.position.lat, stop.position.lon)
						const gmaps = googleMapsUrl(stop.position.lat, stop.position.lon)
						metaRows.push(
							`<span class="tb-links">${escapeHtml(coords)} · `
							+ `<a href="${escapeHtml(gmaps)}" target="_blank" rel="noopener noreferrer">Google Maps</a> · `
							+ `<a href="${escapeHtml(osm)}" target="_blank" rel="noopener noreferrer">OpenStreetMap</a></span>`,
						)
					}
					if (metaRows.length > 0) {
						parts.push(`<div class="tb-tl-meta">${metaRows.join(' · ')}</div>`)
					}
					if (place?.description && place.description.trim() !== '' && place.description.trim() !== stop.stop.note?.trim()) {
						parts.push(`<div class="tb-tl-desc">${escapeHtml(plainTextExcerpt(place.description, 160))}</div>`)
					}
					if (stop.stop.note && stop.stop.note.trim() !== '') {
						parts.push(`<div class="tb-tl-note tb-md">${renderMarkdownHtml(stop.stop.note)}</div>`)
					}
					parts.push('</div>')

					if (gallery.singleSrc !== null) {
						parts.push(`<figure class="tb-tl-single-photo"><img src="${escapeHtml(gallery.singleSrc)}" alt="" loading="eager"></figure>`)
					}
					parts.push('</div>')

					if (gallery.html !== '') {
						parts.push(gallery.html)
					}
					parts.push('</div>')
					parts.push('</div>')
				}
				parts.push('</div>')
			}

			// Loose day photos
			if (day.loose.length > 0 && options.photoMode !== 'none') {
				const { shown: looseShown, hiddenCount: looseHidden } = selectedPhotosForGroup(day.loose, options.photoMode)
				const looseBlock = renderStopGalleryHtml(looseShown, looseHidden, data, resolvedPhotos, offlineOnly)
				if (looseBlock.singleSrc !== null) {
					parts.push(`<div class="tb-day-loose"><figure class="tb-tl-single-photo tb-tl-single-photo--loose"><img src="${escapeHtml(looseBlock.singleSrc)}" alt="" loading="eager"></figure>${looseBlock.html}</div>`)
				} else if (looseBlock.html !== '') {
					parts.push(`<div class="tb-day-loose">${looseBlock.html}</div>`)
				}
			}

			// Day Note visually differentiated at the end of the day's timeline (like TREK's note card!)
			const dayNote = day.date !== null ? data.trip.dayNotes?.[day.date] : undefined
			if (dayNote && dayNote.trim() !== '') {
				parts.push('<div class="tb-day-note-card">')
				parts.push(`<div class="tb-day-note-card__label">${escapeHtml(t('tripbook', 'Day notes'))}</div>`)
				parts.push(`<div class="tb-md">${renderMarkdownHtml(dayNote)}</div>`)
				parts.push('</div>')
			}

			parts.push('</section>')
		}
		parts.push('</div>')
	}

	if (omittedImagesNote && omittedImagesNote.trim() !== '') {
		parts.push(`<div class="tb-page-body"><p class="tb-notice">${escapeHtml(omittedImagesNote.trim())}</p></div>`)
	}

	parts.push(
		'<div class="tb-page-body">'
		+ `<footer class="tb-footer tb-footer--centered"><span>Tripbook · ${escapeHtml(t('tripbook', 'Exported from Tripbook on {date}', { date: formatIsoToday(data.generatedAt) }))}</span></footer>`
		+ '</div>',
	)
	parts.push('</article>')
	return parts.join('\n')
}

export function buildTripStandaloneHtml(
	data: TripExportData,
	options: TripExportOptions,
	resolvedPhotos?: ReadonlyMap<string, string>,
	lang?: string,
	omittedImagesNote?: string | null,
): string {
	const body = buildTripDossierBodyHtml(data, options, resolvedPhotos, true, omittedImagesNote)
	return wrapStandaloneHtml(data.trip.name, body, lang)
}
