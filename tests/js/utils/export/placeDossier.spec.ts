/*!
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { PlaceSummary } from '../../../../src/api/types.ts'
import type { PlaceExportData, PlacesGuideExportData } from '../../../../src/utils/export/placeDossier.ts'

import { describe, expect, it } from 'vitest'
import {
	buildPlaceDossierBodyHtml,
	buildPlaceMarkdown,
	buildPlacesGeoJson,
	buildPlacesGuideBodyHtml,
	buildPlacesGuideMarkdown,
	buildPlacesGuideStandaloneHtml,
	DEFAULT_PLACE_EXPORT_OPTIONS,
	DEFAULT_PLACES_GUIDE_OPTIONS,
} from '../../../../src/utils/export/placeDossier.ts'

const NOW = '2026-07-01T10:00:00Z'

function makePlace(overrides: Partial<PlaceSummary> = {}): PlaceSummary {
	return {
		id: 'p1',
		version: 1,
		deleted: false,
		createdAt: NOW,
		updatedAt: NOW,
		name: 'Sagrada Família',
		description: 'Book **tower tickets** in advance.',
		latitude: 41.4036,
		longitude: 2.1744,
		locationText: 'Barcelona, Spain',
		category: 'place',
		status: 'visited',
		rating: 5,
		link: 'https://sagradafamilia.org',
		sourceUrl: 'https://en.wikipedia.org/wiki/Sagrada_Fam%C3%ADlia',
		tags: ['architecture', 'gaudi'],
		coverPhotoId: 'ph1',
		travel: { durationS: 3600, distanceM: 95_000, status: 'ok' },
		...overrides,
	}
}

describe('placeDossier', () => {
	it('builds Markdown and editorial HTML for a single place', () => {
		const place = makePlace()
		const data: PlaceExportData = {
			place,
			categoryName: 'Place',
			travelSummary: '1 h · 95 km',
			collections: ['Catalonia Highlights'],
			visits: [{ tripId: 't1', tripName: 'Spain 2026', stopId: 's1', date: '2026-05-03' }],
			photos: [
				{
					id: 'ph1',
					version: 1,
					deleted: false,
					createdAt: NOW,
					updatedAt: NOW,
					placeId: 'p1',
					fileId: 10,
					mime: 'image/jpeg',
					position: 0,
					caption: 'Facade',
					attribution: null,
					sourceUrl: null,
				},
			],
			coverPhotoUrl: '/photos/ph1/hero',
			mapImageDataUrl: 'data:image/png;base64,MAP',
			photoUrlFor: (id) => `/photos/${id}/thumb`,
			generatedAt: new Date(2026, 6, 15),
		}

		const md = buildPlaceMarkdown(data, DEFAULT_PLACE_EXPORT_OPTIONS)
		expect(md).toContain('# Sagrada Família')
		expect(md).toContain('★★★★★ (5/5)')
		expect(md).toContain('Barcelona, Spain')
		expect(md).toContain('Catalonia Highlights')
		expect(md).toContain('#architecture #gaudi')
		expect(md).toContain('Spain 2026')

		const html = buildPlaceDossierBodyHtml(data, DEFAULT_PLACE_EXPORT_OPTIONS)
		expect(html).toContain('Sagrada Família')
		expect(html).toContain('data:image/png;base64,MAP')
		expect(html).toContain('<strong>tower tickets</strong>')
		expect(html).toContain('/photos/ph1/thumb')
	})

	it('builds collection / places guide in Markdown, print HTML and offline HTML', () => {
		const guide: PlacesGuideExportData = {
			title: 'Barcelona Weekend',
			description: 'Best food & sights',
			filterSummary: 'Filtered selection',
			places: [
				makePlace(),
				makePlace({
					id: 'p2',
					name: 'Secret Café',
					latitude: null,
					longitude: null,
					status: 'planned',
					rating: null,
					coverPhotoId: null,
					travel: null,
				}),
			],
			homeSet: true,
			categoryNameFor: () => 'Place',
			coverUrlFor: (place) => place.coverPhotoId ? `/cover/${place.coverPhotoId}` : null,
			generatedAt: new Date(2026, 6, 15),
		}

		const md = buildPlacesGuideMarkdown(guide, DEFAULT_PLACES_GUIDE_OPTIONS)
		expect(md).toContain('# Barcelona Weekend')
		expect(md).toContain('## 1. Sagrada Família')
		expect(md).toContain('## 2. Secret Café')

		const body = buildPlacesGuideBodyHtml(guide, DEFAULT_PLACES_GUIDE_OPTIONS)
		expect(body).toContain('Barcelona Weekend')
		expect(body).toContain('tb-place-card--no-thumb')

		const standalone = buildPlacesGuideStandaloneHtml(
			guide,
			DEFAULT_PLACES_GUIDE_OPTIONS,
			new Map([['p1', 'data:image/jpeg;base64,THUMB']]),
			'es',
		)
		expect(standalone).toContain('<html lang="es">')
		expect(standalone).toContain('data:image/jpeg;base64,THUMB')
		expect(standalone).not.toContain('/cover/ph1')
	})

	it('exports RFC 7946 GeoJSON with coordinates [lon, lat] and null geometry for unlocated places', () => {
		const raw = buildPlacesGeoJson([
			makePlace(),
			makePlace({ id: 'p2', name: 'No Coords', latitude: null, longitude: null, tags: [] }),
		], () => 'Place')

		const parsed = JSON.parse(raw) as {
			type: string
			features: Array<{
				type: string
				geometry: { type: string, coordinates: [number, number] } | null
				properties: Record<string, unknown>
			}>
		}
		expect(parsed.type).toBe('FeatureCollection')
		expect(parsed.features).toHaveLength(2)
		expect(parsed.features[0]?.geometry).toEqual({ type: 'Point', coordinates: [2.1744, 41.4036] })
		expect(parsed.features[0]?.properties).toMatchObject({
			name: 'Sagrada Família',
			category: 'place',
			status: 'visited',
			rating: 5,
			locationText: 'Barcelona, Spain',
			tags: ['architecture', 'gaudi'],
		})
		expect(parsed.features[1]?.geometry).toBeNull()
	})
})
