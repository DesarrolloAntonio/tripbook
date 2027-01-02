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
import type { StopDay, TripFigures, TripStop } from '../../models/tripStops.ts'

import { n, t } from '../../l10n.ts'
import { tripRange } from '../../models/trip.ts'
import { legBetween, previousStopOfDay, routeLegBetween } from '../../models/tripStops.ts'
import { formatDistance } from '../formatTravel.ts'
import { formatTripRange } from '../formatTripDates.ts'
import { googleMapsUrl, openStreetMapUrl } from '../mapLinks.ts'
import { dayHeading, legText, stopTitle, transferLegText } from '../stopLabels.ts'
import {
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

function figureStats(data: TripExportData): Array<{ value: string, label: string }> {
	const stats: Array<{ value: string, label: string }> = []
	if (data.figures.days > 0) {
		stats.push({ value: String(data.figures.days), label: n('tripbook', 'Day', 'Days', data.figures.days) })
	}
	if (data.figures.stops > 0) {
		stats.push({ value: String(data.figures.stops), label: n('tripbook', 'Stop', 'Stops', data.figures.stops) })
	}
	if (data.figures.distanceM !== null && data.figures.distanceM >= 500) {
		const distance = formatDistance(data.figures.distanceM)
		stats.push({ value: data.distanceEstimated ? `≈ ${distance}` : distance, label: t('tripbook', 'Distance') })
	}
	if (data.figures.photos > 0) {
		stats.push({ value: String(data.figures.photos), label: n('tripbook', 'Photo', 'Photos', data.figures.photos) })
	}
	return stats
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

/** Builds a clean, portable Markdown trip dossier for Nextcloud Notes, Obsidian or Notion. */
export function buildTripMarkdown(data: TripExportData, options: TripExportOptions): string {
	const lines: string[] = []
	const range = formatTripRange(tripRange(data.trip, data.trip.photos, data.trip.stops))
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
	if (embedded !== undefined) {
		return embedded
	}
	return fallbackUrl
}

function renderPhotosRowsHtml(
	photos: TripPhoto[],
	mode: TripExportPhotoMode,
	data: TripExportData,
	resolved?: ReadonlyMap<string, string>,
	offlineOnly = false,
): { html: string, renderedCount: number } {
	const { shown, hiddenCount } = selectedPhotosForGroup(photos, mode)
	if (shown.length === 0) {
		return { html: '', renderedCount: 0 }
	}
	const sources: string[] = []
	for (const photo of shown) {
		const src = resolvePhotoSrc(photo.id, data.photoUrlFor(photo.id), resolved, offlineOnly)
		if (src !== null) {
			sources.push(src)
		}
	}
	if (sources.length === 0) {
		return { html: '', renderedCount: 0 }
	}
	const rows = chunkBalancedRows(sources, 4)
	const rowHtml = rows.map((row) => {
		const countClass = `tb-photo-row--${Math.min(4, Math.max(1, row.length))}`
		const imgs = row.map((src) => `<img src="${escapeHtml(src)}" alt="" loading="eager">`).join('')
		return `<div class="tb-photo-row ${countClass}">${imgs}</div>`
	}).join('')
	const omittedByCapOrMode = hiddenCount + (shown.length - sources.length)
	const moreNote = omittedByCapOrMode > 0
		? `<p class="tb-photos__more">${escapeHtml(n('tripbook', '+%n more photo', '+%n more photos', omittedByCapOrMode))}</p>`
		: ''
	return {
		html: `<div class="tb-photo-rows">${rowHtml}</div>${moreNote}`,
		renderedCount: sources.length,
	}
}

/**
 * Builds the inner editorial HTML of a trip dossier, shared by both
 * print-to-PDF and standalone offline `.html` exports.
 */
export function buildTripDossierBodyHtml(
	data: TripExportData,
	options: TripExportOptions,
	resolvedPhotos?: ReadonlyMap<string, string>,
	offlineOnly = false,
	omittedImagesNote?: string | null,
): string {
	const parts: string[] = ['<article class="tb-dossier">']
	const range = formatTripRange(tripRange(data.trip, data.trip.photos, data.trip.stops))
	const placesById = placeMapOf(data.places)

	// Magazine Hero Cover
	parts.push('<header class="tb-hero">')
	if (options.includeSummary && options.photoMode !== 'none' && data.coverPhotoUrl !== null) {
		const coverSrc = resolvePhotoSrc('cover', data.coverPhotoUrl, resolvedPhotos, offlineOnly)
		if (coverSrc !== null) {
			parts.push(`<img class="tb-hero__cover" src="${escapeHtml(coverSrc)}" alt="">`)
		}
	}
	parts.push(`<p class="tb-hero__eyebrow">${escapeHtml(t('tripbook', 'Trip dossier'))}</p>`)
	parts.push(`<h1 class="tb-hero__title">${escapeHtml(data.trip.name)}</h1>`)
	if (range) {
		parts.push(`<p class="tb-hero__subtitle">${escapeHtml(range)}</p>`)
	}
	if (options.includeSummary) {
		const stats = figureStats(data)
		if (stats.length > 0) {
			parts.push('<div class="tb-stats-bar">')
			for (const stat of stats) {
				parts.push(`<div class="tb-stat"><span class="tb-stat__value">${escapeHtml(stat.value)}</span><span class="tb-stat__label">${escapeHtml(stat.label)}</span></div>`)
			}
			parts.push('</div>')
		}
	}
	parts.push('</header>')

	// Trip notes
	if (options.includeSummary && data.trip.notes && data.trip.notes.trim() !== '') {
		parts.push('<section class="tb-section">')
		parts.push(`<h2 class="tb-section__title">${escapeHtml(t('tripbook', 'Trip notes'))}</h2>`)
		parts.push(`<div class="tb-callout tb-md">${renderMarkdownHtml(data.trip.notes)}</div>`)
		parts.push('</section>')
	}

	// Route map snapshot (in offline HTML, only emit when it is an embedded data:image URI)
	const mapSrc = options.includeMap && data.mapImageDataUrl !== null
		? (offlineOnly ? (isEmbeddedImageUri(data.mapImageDataUrl) ? data.mapImageDataUrl : null) : data.mapImageDataUrl)
		: null
	if (mapSrc !== null) {
		parts.push('<section class="tb-section">')
		parts.push(`<h2 class="tb-section__title">${escapeHtml(t('tripbook', 'Route map'))}</h2>`)
		parts.push(`<div class="tb-map-box"><img src="${escapeHtml(mapSrc)}" alt="${escapeHtml(data.trip.name)}"></div>`)
		parts.push('</section>')
	}

	// Compact Day-at-a-glance index on Page 1 for multi-day itineraries
	if (options.includeSummary && options.includeItinerary && data.days.length >= 2) {
		parts.push('<section class="tb-section">')
		parts.push(`<h2 class="tb-section__title">${escapeHtml(t('tripbook', 'At a glance'))}</h2>`)
		parts.push('<div class="tb-day-index">')
		for (const day of data.days) {
			const stopCount = day.stops.length
			const photoCount = day.stops.reduce((sum, stop) => sum + stop.photos.length, 0) + day.loose.length
			const metaParts: string[] = []
			if (stopCount > 0) {
				metaParts.push(n('tripbook', '%n stop', '%n stops', stopCount))
			}
			if (photoCount > 0) {
				metaParts.push(n('tripbook', '%n photo', '%n photos', photoCount))
			}
			parts.push(
				`<div class="tb-day-index__item"><div class="tb-day-index__title">${escapeHtml(dayHeading(data.firstDate, day))}</div>`
				+ (metaParts.length > 0 ? `<div class="tb-day-index__meta">${escapeHtml(metaParts.join(' · '))}</div>` : '')
				+ '</div>',
			)
		}
		parts.push('</div>')
		parts.push('</section>')
	}

	// Bookings
	if (options.includeBookings && data.bookings.length > 0) {
		parts.push('<section class="tb-section">')
		parts.push(`<h2 class="tb-section__title">${escapeHtml(t('tripbook', 'Bookings'))}</h2>`)
		const compactBookings = data.bookings.length >= 2 && data.bookings.every((b) => (b.notes?.trim().length ?? 0) < 120)
		parts.push(`<div class="${compactBookings ? 'tb-card-grid' : 'tb-card-list'}">`)
		for (const booking of data.bookings) {
			parts.push('<div class="tb-card">')
			parts.push('<div class="tb-card__head">')
			parts.push(`<div><span class="tb-pill">${escapeHtml(bookingKindLabel(booking.kind))}</span> <span class="tb-card__title">${escapeHtml(booking.title)}</span></div>`)
			if (booking.confirmationCode) {
				parts.push(`<span class="tb-code">${escapeHtml(booking.confirmationCode)}</span>`)
			}
			parts.push('</div>')

			const metaRows: string[] = []
			const schedule = bookingSchedule(booking)
			if (schedule) {
				metaRows.push(escapeHtml(schedule))
			}
			const loc = bookingLocation(booking)
			if (loc) {
				metaRows.push(escapeHtml(loc))
			}
			if (booking.provider) {
				metaRows.push(escapeHtml(booking.provider))
			}
			const href = safeHref(booking.url)
			if (href) {
				metaRows.push(`<a href="${escapeHtml(href)}" target="_blank" rel="noopener noreferrer">${escapeHtml(t('tripbook', 'Booking link'))}</a>`)
			}
			if (metaRows.length > 0) {
				parts.push(`<p class="tb-card__meta">${metaRows.join(' · ')}</p>`)
			}
			if (booking.notes && booking.notes.trim() !== '') {
				parts.push(`<div class="tb-stop__note tb-md">${renderMarkdownHtml(booking.notes)}</div>`)
			}
			parts.push('</div>')
		}
		parts.push('</div>')
		parts.push('</section>')
	}

	// Expenses & Budget
	const hasBudget = data.trip.budgetAmount !== null && data.trip.budgetAmount > 0 && data.trip.budgetCurrency !== null
	if (options.includeExpenses && (data.expenses.length > 0 || hasBudget)) {
		parts.push('<section class="tb-section">')
		parts.push(`<h2 class="tb-section__title">${escapeHtml(t('tripbook', 'Expenses'))}</h2>`)
		const totals = totalsByCurrency(data.expenses)
		parts.push('<div class="tb-kpi-row">')
		let budgetRatio: number | null = null
		if (hasBudget && data.trip.budgetCurrency !== null && data.trip.budgetAmount !== null) {
			const spent = totals.find((entry) => entry.currency === data.trip.budgetCurrency)?.amount ?? 0
			budgetRatio = spent / data.trip.budgetAmount
			const tone = budgetRatio > 1 ? 'tb-pill--danger' : (budgetRatio >= 0.8 ? 'tb-pill--warn' : 'tb-pill--ok')
			parts.push(`<span class="tb-pill ${tone}">${escapeHtml(t('tripbook', 'Budget'))}: ${escapeHtml(formatMoney(spent, data.trip.budgetCurrency))} / ${escapeHtml(formatMoney(data.trip.budgetAmount, data.trip.budgetCurrency))}</span>`)
		}
		for (const total of totals) {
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
	if (options.includeChecklist && data.checklist.length > 0) {
		const doneCount = data.checklist.filter((item) => item.checked).length
		parts.push('<section class="tb-section">')
		parts.push(`<h2 class="tb-section__title">${escapeHtml(t('tripbook', 'Checklist'))} (${doneCount}/${data.checklist.length})</h2>`)
		parts.push('<div class="tb-checklist-grid">')
		for (const group of groupChecklist(data.checklist)) {
			parts.push('<div class="tb-checklist-group">')
			parts.push(`<h3 class="tb-checklist-group__title">${escapeHtml(group.category)}</h3>`)
			parts.push('<ul class="tb-checklist-items">')
			for (const item of group.items) {
				const qty = item.quantity > 1 ? ` ×${item.quantity}` : ''
				const checkedAttr = item.checked ? ' checked' : ''
				const itemClass = item.checked ? 'tb-checklist-item tb-checklist-item--checked' : 'tb-checklist-item'
				parts.push(`<li class="${itemClass}"><label><input type="checkbox"${checkedAttr}> ${escapeHtml(item.label + qty)}</label></li>`)
			}
			parts.push('</ul></div>')
		}
		parts.push('</div>')
		parts.push('</section>')
	}

	// Day-by-day itinerary with flow-friendly pagination
	if (options.includeItinerary && data.days.length > 0) {
		parts.push('<section class="tb-section">')
		parts.push(`<h2 class="tb-section__title">${escapeHtml(t('tripbook', 'Itinerary'))}</h2>`)
		for (const day of data.days) {
			parts.push('<div class="tb-day">')
			parts.push('<div class="tb-day__head">')
			parts.push(`<h3 class="tb-day__title">${escapeHtml(dayHeading(data.firstDate, day))}</h3>`)
			if (day.stops.length > 0) {
				parts.push(`<span class="tb-day__count">${escapeHtml(n('tripbook', '%n stop', '%n stops', day.stops.length))}</span>`)
			}
			parts.push('</div>')

			const dayNote = day.date !== null ? data.trip.dayNotes?.[day.date] : undefined
			if (dayNote && dayNote.trim() !== '') {
				parts.push(`<div class="tb-day__note tb-md">${renderMarkdownHtml(dayNote)}</div>`)
			}

			const transferFrom = previousStopOfDay(data.stops, day)
			if (transferFrom !== null && day.stops[0] !== undefined) {
				const leg = legBetween(transferFrom, day.stops[0], routeLegBetween(data.route, transferFrom.stop.id, day.stops[0].stop.id))
				const text = transferLegText(leg)
				if (text !== null) {
					parts.push(`<p class="tb-leg">${escapeHtml(text)}</p>`)
				}
			}

			for (let idx = 0; idx < day.stops.length; idx++) {
				const stop = day.stops[idx]!
				if (idx > 0) {
					const prev = day.stops[idx - 1]!
					const leg = legBetween(prev, stop, routeLegBetween(data.route, prev.stop.id, stop.stop.id))
					const text = legText(leg)
					if (text !== null) {
						parts.push(`<p class="tb-leg">${escapeHtml(text)}</p>`)
					}
				}
				const place = confirmedPlaceOf(stop, placesById)
				const { shown: stopShown, hiddenCount: stopHidden } = selectedPhotosForGroup(stop.photos, options.photoMode)
				const singleSrc = stopShown.length === 1 && stopHidden === 0
					? resolvePhotoSrc(stopShown[0]!.id, data.photoUrlFor(stopShown[0]!.id), resolvedPhotos, offlineOnly)
					: null
				const photoBlock = singleSrc !== null
					? { html: '', renderedCount: 1 }
					: renderPhotosRowsHtml(stop.photos, options.photoMode, data, resolvedPhotos, offlineOnly)
				const hasMultiPhotos = singleSrc === null && photoBlock.renderedCount > 0

				const stopClasses = singleSrc !== null
					? 'tb-stop tb-stop--compact tb-stop--single-photo'
					: (hasMultiPhotos ? 'tb-stop' : 'tb-stop tb-stop--compact')
				parts.push(`<div class="${stopClasses}">`)
				parts.push(`<div class="tb-stop__top${hasMultiPhotos ? ' tb-stop__top--with-photos' : ''}">`)
				parts.push('<div class="tb-stop__head">')
				parts.push(`<span class="tb-stop__num">${stop.number}</span>`)
				parts.push(`<h4 class="tb-stop__title">${escapeHtml(stopTitle(stop))}</h4>`)
				parts.push('</div>')

				const metaBits: string[] = []
				if (place?.locationText) {
					metaBits.push(`<span>${escapeHtml(place.locationText)}</span>`)
				}
				if (stop.position !== null) {
					const coords = formatCoords(stop.position.lat, stop.position.lon)
					const osm = openStreetMapUrl(stop.position.lat, stop.position.lon)
					const gmaps = googleMapsUrl(stop.position.lat, stop.position.lon)
					metaBits.push(
						`<span class="tb-links">${escapeHtml(coords)} · `
						+ `<a href="${escapeHtml(gmaps)}" target="_blank" rel="noopener noreferrer">Google Maps</a> · `
						+ `<a href="${escapeHtml(osm)}" target="_blank" rel="noopener noreferrer">OpenStreetMap</a></span>`,
					)
				}
				if (metaBits.length > 0) {
					parts.push(`<div class="tb-stop__meta">${metaBits.join('')}</div>`)
				}
				if (stop.stop.note && stop.stop.note.trim() !== '') {
					parts.push(`<div class="tb-stop__note tb-md">${renderMarkdownHtml(stop.stop.note)}</div>`)
				}
				parts.push('</div>')

				if (singleSrc !== null) {
					parts.push(`<img class="tb-stop__single-img" src="${escapeHtml(singleSrc)}" alt="" loading="eager">`)
				} else if (photoBlock.html !== '') {
					parts.push(photoBlock.html)
				}
				parts.push('</div>')
			}

			if (day.loose.length > 0) {
				const looseBlock = renderPhotosRowsHtml(day.loose, options.photoMode, data, resolvedPhotos, offlineOnly)
				if (looseBlock.html !== '') {
					parts.push(looseBlock.html)
				}
			}
			parts.push('</div>')
		}
		parts.push('</section>')
	}

	if (omittedImagesNote && omittedImagesNote.trim() !== '') {
		parts.push(`<p class="tb-notice">${escapeHtml(omittedImagesNote.trim())}</p>`)
	}

	parts.push(`<footer class="tb-footer"><span>Tripbook</span><span>${escapeHtml(t('tripbook', 'Exported from Tripbook on {date}', { date: formatIsoToday(data.generatedAt) }))}</span></footer>`)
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
