/*!
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Photo, Place, PlaceSummary, PlaceVisit } from '../../api/types.ts'

import { n, t } from '../../l10n.ts'
import { travelText } from '../formatTravel.ts'
import { googleMapsUrl, openStreetMapUrl } from '../mapLinks.ts'
import {
	escapeHtml,
	formatIsoToday,
	renderMarkdownHtml,
	safeHref,
	wrapStandaloneHtml,
} from './exportHelpers.ts'

export type PlaceExportFormat = 'pdf' | 'html' | 'markdown' | 'geojson'

export interface PlaceExportOptions {
	includeMap: boolean
	includePhotos: boolean
	includeVisits: boolean
	embedPhotosInHtml: boolean
}

export interface PlaceExportData {
	place: Place
	categoryName: string
	travelSummary: string | null
	collections: string[]
	visits: PlaceVisit[]
	photos: Photo[]
	coverPhotoUrl: string | null
	mapImageDataUrl: string | null
	photoUrlFor: (photoId: string) => string
	generatedAt?: Date
}

export interface PlacesGuideExportOptions {
	includeDescriptions: boolean
	includeThumbnails: boolean
	embedPhotosInHtml: boolean
}

export interface PlacesGuideExportData {
	title: string
	description: string | null
	filterSummary: string | null
	places: PlaceSummary[]
	homeSet: boolean
	categoryNameFor: (categoryKey: string) => string
	coverUrlFor: (place: PlaceSummary) => string | null
	generatedAt?: Date
}

export const DEFAULT_PLACE_EXPORT_OPTIONS: PlaceExportOptions = {
	includeMap: true,
	includePhotos: true,
	includeVisits: true,
	embedPhotosInHtml: true,
}

export const DEFAULT_PLACES_GUIDE_OPTIONS: PlacesGuideExportOptions = {
	includeDescriptions: true,
	includeThumbnails: true,
	embedPhotosInHtml: true,
}

export const MAX_GUIDE_EMBEDDED_THUMBS = 80

function statusLabel(status: Place['status']): string {
	return status === 'visited' ? t('tripbook', 'Visited') : t('tripbook', 'Planned')
}

function ratingStars(rating: number | null): string | null {
	if (rating === null || rating < 1) {
		return null
	}
	const clamped = Math.min(5, Math.max(1, Math.round(rating)))
	return `${'★'.repeat(clamped)}${'☆'.repeat(5 - clamped)} (${clamped}/5)`
}

function formatCoords(lat: number, lon: number): string {
	return `${lat.toFixed(5)}, ${lon.toFixed(5)}`
}

export function collectPlaceExportPhotoEntries(
	data: PlaceExportData,
	options: PlaceExportOptions,
): Array<readonly [string, string]> {
	if (!options.includePhotos) {
		return []
	}
	const entries = new Map<string, string>()
	if (data.coverPhotoUrl !== null) {
		entries.set('cover', data.coverPhotoUrl)
	}
	for (const photo of data.photos) {
		if (!entries.has(photo.id)) {
			entries.set(photo.id, data.photoUrlFor(photo.id))
		}
	}
	return [...entries.entries()]
}

export function collectPlacesGuideCoverEntries(
	data: PlacesGuideExportData,
	options: PlacesGuideExportOptions,
	maxThumbs = MAX_GUIDE_EMBEDDED_THUMBS,
): Array<readonly [string, string]> {
	if (!options.includeThumbnails) {
		return []
	}
	const entries: Array<readonly [string, string]> = []
	for (const place of data.places) {
		if (entries.length >= maxThumbs) {
			break
		}
		const url = data.coverUrlFor(place)
		if (url !== null) {
			entries.push([place.id, url])
		}
	}
	return entries
}

/** Builds a clean Markdown sheet for a single place. */
export function buildPlaceMarkdown(data: PlaceExportData, options: PlaceExportOptions): string {
	const { place } = data
	const lines: string[] = [`# ${place.name}`, '']

	const badges = [data.categoryName, statusLabel(place.status)]
	const stars = ratingStars(place.rating)
	if (stars !== null) {
		badges.push(stars)
	}
	lines.push(`**${badges.join(' · ')}**`)
	lines.push('')

	if (place.locationText) {
		lines.push(`- **${t('tripbook', 'Location')}**: ${place.locationText}`)
	}
	if (place.latitude !== null && place.longitude !== null) {
		const coords = formatCoords(place.latitude, place.longitude)
		const gmaps = googleMapsUrl(place.latitude, place.longitude)
		const osm = openStreetMapUrl(place.latitude, place.longitude)
		lines.push(`- **${t('tripbook', 'Coordinates')}**: ${coords} ([Google Maps](${gmaps}) · [OpenStreetMap](${osm}))`)
	}
	if (data.travelSummary) {
		lines.push(`- **${t('tripbook', 'From home')}**: ${data.travelSummary}`)
	}
	const linkHref = safeHref(place.link)
	if (linkHref) {
		lines.push(`- **${t('tripbook', 'Website')}**: ${linkHref}`)
	}
	const sourceHref = safeHref(place.sourceUrl)
	if (sourceHref) {
		lines.push(`- **${t('tripbook', 'Source')}**: ${sourceHref}`)
	}
	if (data.collections.length > 0) {
		lines.push(`- **${t('tripbook', 'Collections')}**: ${data.collections.join(', ')}`)
	}
	if (place.tags.length > 0) {
		lines.push(`- **${t('tripbook', 'Tags')}**: ${place.tags.map((tag) => `#${tag}`).join(' ')}`)
	}
	lines.push('')

	if (place.description && place.description.trim() !== '') {
		lines.push(`## ${t('tripbook', 'Description')}`)
		lines.push('')
		lines.push(place.description.trim())
		lines.push('')
	}

	if (options.includeVisits && data.visits.length > 0) {
		lines.push(`## ${t('tripbook', 'Trip visits')}`)
		lines.push('')
		for (const visit of data.visits) {
			lines.push(visit.date ? `- **${visit.tripName}** (${visit.date})` : `- **${visit.tripName}**`)
		}
		lines.push('')
	}

	lines.push('---')
	lines.push(`*${t('tripbook', 'Exported from Tripbook on {date}', { date: formatIsoToday(data.generatedAt) })}*`)
	return `${lines.join('\n').trim()}\n`
}

/** Builds the inner editorial HTML for a single place sheet (used by PDF/Print and Offline HTML). */
export function buildPlaceDossierBodyHtml(
	data: PlaceExportData,
	options: PlaceExportOptions,
	resolvedPhotos?: ReadonlyMap<string, string>,
	offlineOnly = false,
): string {
	const { place } = data
	const parts: string[] = ['<article class="tb-dossier">']

	parts.push('<header class="tb-hero">')
	if (options.includePhotos && data.coverPhotoUrl !== null) {
		const coverSrc = resolvedPhotos !== undefined
			? (resolvedPhotos.get('cover') ?? (offlineOnly ? null : data.coverPhotoUrl))
			: data.coverPhotoUrl
		if (coverSrc !== null) {
			parts.push(`<img class="tb-hero__cover" src="${escapeHtml(coverSrc)}" alt="">`)
		}
	}
	parts.push(`<p class="tb-hero__eyebrow">${escapeHtml(data.categoryName)}</p>`)
	parts.push(`<h1 class="tb-hero__title">${escapeHtml(place.name)}</h1>`)
	if (place.locationText) {
		parts.push(`<p class="tb-hero__subtitle">${escapeHtml(place.locationText)}</p>`)
	}
	parts.push('<div class="tb-kpi-row">')
	parts.push(`<span class="tb-pill ${place.status === 'visited' ? 'tb-pill--ok' : 'tb-pill--accent'}">${escapeHtml(statusLabel(place.status))}</span>`)
	const stars = ratingStars(place.rating)
	if (stars !== null) {
		parts.push(`<span class="tb-pill tb-pill--warn">${escapeHtml(stars)}</span>`)
	}
	if (data.travelSummary) {
		parts.push(`<span class="tb-pill">${escapeHtml(data.travelSummary)}</span>`)
	}
	parts.push('</div>')
	parts.push('</header>')

	// Key facts grid
	const facts: Array<{ label: string, html: string }> = []
	if (place.latitude !== null && place.longitude !== null) {
		const coords = formatCoords(place.latitude, place.longitude)
		const gmaps = googleMapsUrl(place.latitude, place.longitude)
		const osm = openStreetMapUrl(place.latitude, place.longitude)
		facts.push({
			label: t('tripbook', 'Coordinates'),
			html: `${escapeHtml(coords)}<br><span class="tb-links"><a href="${escapeHtml(gmaps)}" target="_blank" rel="noopener noreferrer">Google Maps</a> · <a href="${escapeHtml(osm)}" target="_blank" rel="noopener noreferrer">OpenStreetMap</a></span>`,
		})
	}
	const linkHref = safeHref(place.link)
	if (linkHref) {
		facts.push({
			label: t('tripbook', 'Website'),
			html: `<a href="${escapeHtml(linkHref)}" target="_blank" rel="noopener noreferrer">${escapeHtml(linkHref)}</a>`,
		})
	}
	const sourceHref = safeHref(place.sourceUrl)
	if (sourceHref) {
		facts.push({
			label: t('tripbook', 'Source'),
			html: `<a href="${escapeHtml(sourceHref)}" target="_blank" rel="noopener noreferrer">${escapeHtml(sourceHref)}</a>`,
		})
	}
	if (data.collections.length > 0) {
		facts.push({
			label: t('tripbook', 'Collections'),
			html: escapeHtml(data.collections.join(', ')),
		})
	}

	if (facts.length > 0) {
		parts.push('<section class="tb-section"><dl class="tb-facts">')
		for (const fact of facts) {
			parts.push(`<div class="tb-facts__row"><dt class="tb-facts__label">${escapeHtml(fact.label)}</dt><dd class="tb-facts__value">${fact.html}</dd></div>`)
		}
		parts.push('</dl></section>')
	}

	if (place.tags.length > 0) {
		parts.push('<section class="tb-section">')
		parts.push(`<h2 class="tb-section__title">${escapeHtml(t('tripbook', 'Tags'))}</h2>`)
		parts.push('<ul class="tb-tags">')
		for (const tag of place.tags) {
			parts.push(`<li>${escapeHtml(tag)}</li>`)
		}
		parts.push('</ul></section>')
	}

	if (options.includeMap && data.mapImageDataUrl !== null) {
		parts.push('<section class="tb-section">')
		parts.push(`<h2 class="tb-section__title">${escapeHtml(t('tripbook', 'Map'))}</h2>`)
		parts.push(`<div class="tb-map-box"><img src="${escapeHtml(data.mapImageDataUrl)}" alt="${escapeHtml(place.name)}"></div>`)
		parts.push('</section>')
	}

	if (place.description && place.description.trim() !== '') {
		parts.push('<section class="tb-section">')
		parts.push(`<h2 class="tb-section__title">${escapeHtml(t('tripbook', 'Description'))}</h2>`)
		parts.push(`<div class="tb-md">${renderMarkdownHtml(place.description)}</div>`)
		parts.push('</section>')
	}

	if (options.includeVisits && data.visits.length > 0) {
		parts.push('<section class="tb-section">')
		parts.push(`<h2 class="tb-section__title">${escapeHtml(t('tripbook', 'Trip visits'))}</h2>`)
		parts.push('<div class="tb-card-list">')
		for (const visit of data.visits) {
			parts.push('<div class="tb-card">')
			parts.push(`<div class="tb-card__head"><span class="tb-card__title">${escapeHtml(visit.tripName)}</span>${visit.date ? `<span class="tb-pill">${escapeHtml(visit.date)}</span>` : ''}</div>`)
			parts.push('</div>')
		}
		parts.push('</div></section>')
	}

	if (options.includePhotos && data.photos.length > 0) {
		const imgs: string[] = []
		for (const photo of data.photos) {
			const fallback = data.photoUrlFor(photo.id)
			const src = resolvedPhotos !== undefined
				? (resolvedPhotos.get(photo.id) ?? (offlineOnly ? null : fallback))
				: fallback
			if (src !== null) {
				imgs.push(`<img src="${escapeHtml(src)}" alt="${escapeHtml(photo.caption ?? '')}" loading="eager">`)
			}
		}
		if (imgs.length > 0) {
			parts.push('<section class="tb-section">')
			parts.push(`<h2 class="tb-section__title">${escapeHtml(t('tripbook', 'Photos'))}</h2>`)
			parts.push(`<div class="tb-photos">${imgs.join('')}</div>`)
			parts.push('</section>')
		}
	}

	parts.push(`<footer class="tb-footer"><span>Tripbook</span><span>${escapeHtml(t('tripbook', 'Exported from Tripbook on {date}', { date: formatIsoToday(data.generatedAt) }))}</span></footer>`)
	parts.push('</article>')
	return parts.join('\n')
}

export function buildPlaceStandaloneHtml(
	data: PlaceExportData,
	options: PlaceExportOptions,
	resolvedPhotos?: ReadonlyMap<string, string>,
	lang?: string,
): string {
	return wrapStandaloneHtml(data.place.name, buildPlaceDossierBodyHtml(data, options, resolvedPhotos, true), lang)
}

/** Builds a Markdown guide for a collection or filtered list of places. */
export function buildPlacesGuideMarkdown(data: PlacesGuideExportData, options: PlacesGuideExportOptions): string {
	const lines: string[] = [`# ${data.title}`, '']
	if (data.description && data.description.trim() !== '') {
		lines.push(data.description.trim())
		lines.push('')
	}
	const summaryBits = [n('tripbook', '%n place', '%n places', data.places.length)]
	if (data.filterSummary) {
		summaryBits.push(data.filterSummary)
	}
	lines.push(`**${summaryBits.join(' · ')}**`)
	lines.push('')

	for (let index = 0; index < data.places.length; index++) {
		const place = data.places[index]!
		const meta = [data.categoryNameFor(place.category), statusLabel(place.status)]
		const stars = ratingStars(place.rating)
		if (stars !== null) {
			meta.push(stars)
		}
		lines.push(`## ${index + 1}. ${place.name}`)
		lines.push(`*${meta.join(' · ')}*`)
		if (place.locationText) {
			lines.push(`- **${t('tripbook', 'Location')}**: ${place.locationText}`)
		}
		if (place.latitude !== null && place.longitude !== null) {
			const coords = formatCoords(place.latitude, place.longitude)
			const gmaps = googleMapsUrl(place.latitude, place.longitude)
			const osm = openStreetMapUrl(place.latitude, place.longitude)
			lines.push(`- **${t('tripbook', 'Coordinates')}**: ${coords} ([Google Maps](${gmaps}) · [OpenStreetMap](${osm}))`)
		}
		const drive = place.latitude === null ? null : travelText(place.travel, data.homeSet)
		if (drive && place.travel?.status === 'ok') {
			lines.push(`- **${t('tripbook', 'From home')}**: ${drive}`)
		}
		const linkHref = safeHref(place.link)
		if (linkHref) {
			lines.push(`- **${t('tripbook', 'Website')}**: ${linkHref}`)
		}
		if (place.tags.length > 0) {
			lines.push(`- **${t('tripbook', 'Tags')}**: ${place.tags.map((tag) => `#${tag}`).join(' ')}`)
		}
		if (options.includeDescriptions && place.description && place.description.trim() !== '') {
			lines.push('')
			lines.push(place.description.trim())
		}
		lines.push('')
	}

	lines.push('---')
	lines.push(`*${t('tripbook', 'Exported from Tripbook on {date}', { date: formatIsoToday(data.generatedAt) })}*`)
	return `${lines.join('\n').trim()}\n`
}

/** Builds the editorial HTML guide for a collection or list of places. */
export function buildPlacesGuideBodyHtml(
	data: PlacesGuideExportData,
	options: PlacesGuideExportOptions,
	resolvedCovers?: ReadonlyMap<string, string>,
	offlineOnly = false,
): string {
	const parts: string[] = ['<article class="tb-dossier">']
	const visitedCount = data.places.filter((place) => place.status === 'visited').length
	const plannedCount = data.places.length - visitedCount

	parts.push('<header class="tb-hero">')
	parts.push(`<p class="tb-hero__eyebrow">${escapeHtml(t('tripbook', 'Places guide'))}</p>`)
	parts.push(`<h1 class="tb-hero__title">${escapeHtml(data.title)}</h1>`)
	if (data.description && data.description.trim() !== '') {
		parts.push(`<p class="tb-hero__subtitle">${escapeHtml(data.description.trim())}</p>`)
	}
	parts.push('<div class="tb-kpi-row">')
	parts.push(`<span class="tb-pill tb-pill--accent">${escapeHtml(n('tripbook', '%n place', '%n places', data.places.length))}</span>`)
	if (visitedCount > 0) {
		parts.push(`<span class="tb-pill tb-pill--ok">${escapeHtml(t('tripbook', 'Visited'))}: ${visitedCount}</span>`)
	}
	if (plannedCount > 0) {
		parts.push(`<span class="tb-pill">${escapeHtml(t('tripbook', 'Planned'))}: ${plannedCount}</span>`)
	}
	if (data.filterSummary) {
		parts.push(`<span class="tb-pill">${escapeHtml(data.filterSummary)}</span>`)
	}
	parts.push('</div>')
	parts.push('</header>')

	parts.push('<section class="tb-section"><div class="tb-card-list">')
	for (const place of data.places) {
		const rawCover = options.includeThumbnails ? data.coverUrlFor(place) : null
		const coverSrc = rawCover === null
			? null
			: (resolvedCovers !== undefined
					? (resolvedCovers.get(place.id) ?? (offlineOnly ? null : rawCover))
					: rawCover)

		parts.push(`<div class="tb-place-card${coverSrc === null ? ' tb-place-card--no-thumb' : ''}">`)
		if (coverSrc !== null) {
			parts.push(`<img class="tb-place-card__thumb" src="${escapeHtml(coverSrc)}" alt="" loading="eager">`)
		}
		parts.push('<div>')
		parts.push('<div class="tb-card__head">')
		parts.push(`<h3 class="tb-card__title">${escapeHtml(place.name)}</h3>`)
		parts.push('<div class="tb-links">')
		parts.push(`<span class="tb-pill">${escapeHtml(data.categoryNameFor(place.category))}</span>`)
		parts.push(`<span class="tb-pill ${place.status === 'visited' ? 'tb-pill--ok' : ''}">${escapeHtml(statusLabel(place.status))}</span>`)
		const stars = ratingStars(place.rating)
		if (stars !== null) {
			parts.push(`<span class="tb-pill tb-pill--warn">${escapeHtml(stars)}</span>`)
		}
		parts.push('</div></div>')

		const metaBits: string[] = []
		if (place.locationText) {
			metaBits.push(escapeHtml(place.locationText))
		}
		if (place.latitude !== null && place.longitude !== null) {
			const gmaps = googleMapsUrl(place.latitude, place.longitude)
			const osm = openStreetMapUrl(place.latitude, place.longitude)
			metaBits.push(
				`${escapeHtml(formatCoords(place.latitude, place.longitude))} (`
				+ `<a href="${escapeHtml(gmaps)}" target="_blank" rel="noopener noreferrer">Google Maps</a> · `
				+ `<a href="${escapeHtml(osm)}" target="_blank" rel="noopener noreferrer">OSM</a>)`,
			)
		}
		if (place.latitude !== null && place.travel?.status === 'ok') {
			const drive = travelText(place.travel, data.homeSet)
			if (drive) {
				metaBits.push(escapeHtml(drive))
			}
		}
		const linkHref = safeHref(place.link)
		if (linkHref) {
			metaBits.push(`<a href="${escapeHtml(linkHref)}" target="_blank" rel="noopener noreferrer">${escapeHtml(t('tripbook', 'Website'))}</a>`)
		}
		if (metaBits.length > 0) {
			parts.push(`<p class="tb-card__meta">${metaBits.join(' · ')}</p>`)
		}
		if (options.includeDescriptions && place.description && place.description.trim() !== '') {
			parts.push(`<div class="tb-stop__note tb-md">${renderMarkdownHtml(place.description)}</div>`)
		}
		if (place.tags.length > 0) {
			parts.push('<ul class="tb-tags">')
			for (const tag of place.tags) {
				parts.push(`<li>${escapeHtml(tag)}</li>`)
			}
			parts.push('</ul>')
		}
		parts.push('</div></div>')
	}
	parts.push('</div></section>')

	parts.push(`<footer class="tb-footer"><span>Tripbook</span><span>${escapeHtml(t('tripbook', 'Exported from Tripbook on {date}', { date: formatIsoToday(data.generatedAt) }))}</span></footer>`)
	parts.push('</article>')
	return parts.join('\n')
}

export function buildPlacesGuideStandaloneHtml(
	data: PlacesGuideExportData,
	options: PlacesGuideExportOptions,
	resolvedCovers?: ReadonlyMap<string, string>,
	lang?: string,
): string {
	return wrapStandaloneHtml(data.title, buildPlacesGuideBodyHtml(data, options, resolvedCovers, true), lang)
}

/**
 * Exports one or more places as RFC 7946 GeoJSON FeatureCollection,
 * fully round-trip compatible with Tripbook's PlaceImportParser.
 */
export function buildPlacesGeoJson(places: readonly Place[], categoryNameFor?: (categoryKey: string) => string): string {
	const features = places.map((place) => {
		const geometry = place.latitude !== null && place.longitude !== null
			? { type: 'Point', coordinates: [place.longitude, place.latitude] }
			: null
		const properties: Record<string, unknown> = {
			name: place.name,
			category: place.category,
			status: place.status,
		}
		if (categoryNameFor !== undefined) {
			properties.categoryName = categoryNameFor(place.category)
		}
		if (place.locationText !== null) {
			properties.locationText = place.locationText
		}
		if (place.description !== null) {
			properties.description = place.description
		}
		if (place.rating !== null) {
			properties.rating = place.rating
		}
		if (place.link !== null) {
			properties.link = place.link
		}
		if (place.sourceUrl !== null) {
			properties.sourceUrl = place.sourceUrl
		}
		if (place.tags.length > 0) {
			properties.tags = [...place.tags]
		}
		return {
			type: 'Feature',
			geometry,
			properties,
		}
	})

	return `${JSON.stringify({ type: 'FeatureCollection', features }, null, 2)}\n`
}
