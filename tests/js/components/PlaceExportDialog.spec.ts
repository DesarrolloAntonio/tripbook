/*!
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Membership, Photo, PlaceSummary, PlaceVisit } from '../../../src/api/types.ts'
import type * as ExportHelpersModule from '../../../src/utils/export/exportHelpers.ts'

import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import PlaceExportDialog from '../../../src/components/PlaceExportDialog.vue'

const {
	listPhotosMock,
	listPlaceVisitsMock,
	listMembershipsMock,
	listPlacesMock,
	downloadTextFileMock,
	printHtmlDossierMock,
	showSuccessMock,
	showInfoMock,
} = vi.hoisted(() => ({
	listPhotosMock: vi.fn<() => Promise<Photo[]>>(),
	listPlaceVisitsMock: vi.fn<() => Promise<PlaceVisit[]>>(),
	listMembershipsMock: vi.fn<() => Promise<Membership[]>>(),
	listPlacesMock: vi.fn(),
	downloadTextFileMock: vi.fn(),
	printHtmlDossierMock: vi.fn<(html: string, title: string) => Promise<void>>(),
	showSuccessMock: vi.fn(),
	showInfoMock: vi.fn(),
}))

vi.mock('@nextcloud/initial-state', () => ({
	loadState: () => ({
		mapStyleUrl: 'https://tiles.example/style.json',
		homeSet: false,
		heicPreviews: false,
		immichConfigured: false,
		immichPublicUrl: null,
	}),
}))

vi.mock('@nextcloud/dialogs', () => ({
	showSuccess: showSuccessMock,
	showInfo: showInfoMock,
	showError: vi.fn(),
}))

vi.mock('../../../src/api/photos.ts', () => ({
	listPhotos: listPhotosMock,
	photoPreviewUrl: (id: string) => `/photos/${id}/preview`,
}))

vi.mock('../../../src/api/places.ts', () => ({
	listPlaceVisits: listPlaceVisitsMock,
	listPlaces: listPlacesMock,
}))

vi.mock('../../../src/api/memberships.ts', () => ({
	listMemberships: listMembershipsMock,
}))

vi.mock('../../../src/utils/export/exportHelpers.ts', async (importOriginal) => {
	const actual = await importOriginal<typeof ExportHelpersModule>()
	return {
		...actual,
		downloadTextFile: downloadTextFileMock,
		printHtmlDossier: printHtmlDossierMock,
		resolveImageDataUris: vi.fn().mockResolvedValue(new Map()),
	}
})

const NOW = '2026-07-01T10:00:00Z'

function makePlace(id: string, name: string): PlaceSummary {
	return {
		id,
		version: 1,
		deleted: false,
		createdAt: NOW,
		updatedAt: NOW,
		name,
		description: 'Great spot',
		latitude: 40.4168,
		longitude: -3.7038,
		locationText: 'Madrid',
		category: 'place',
		status: 'visited',
		rating: 4,
		link: 'https://example.com',
		sourceUrl: null,
		tags: ['food'],
		coverPhotoId: null,
		travel: null,
	}
}

function buttonNamed(name: string): HTMLButtonElement | undefined {
	return [...document.querySelectorAll('button')].find((button) => button.textContent?.trim() === name)
}

describe('PlaceExportDialog', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		listPhotosMock.mockResolvedValue([])
		listPlaceVisitsMock.mockResolvedValue([{ tripId: 't1', tripName: 'Madrid Weekend', stopId: 's1', date: '2026-05-01' }])
		listMembershipsMock.mockResolvedValue([])
		listPlacesMock.mockReset()
		downloadTextFileMock.mockReset()
		printHtmlDossierMock.mockReset().mockResolvedValue()
		showSuccessMock.mockReset()
		showInfoMock.mockReset()
	})

	afterEach(() => {
		document.body.replaceChildren()
	})

	it('exports a single place to PDF dossier with its map and visits', async () => {
		const wrapper = mount(PlaceExportDialog, {
			attachTo: document.body,
			props: {
				open: true,
				mode: 'place',
				place: makePlace('p1', 'Museo del Prado'),
				captureMapImage: () => 'data:image/png;base64,PLACEMAP',
			},
		})

		await flushPromises()

		expect(document.body.textContent).toContain('Include map')
		expect(document.body.textContent).toContain('Include trip visits (1)')

		buttonNamed('Print / Save as PDF')!.click()
		await flushPromises()

		expect(printHtmlDossierMock).toHaveBeenCalledTimes(1)
		const [html, title] = printHtmlDossierMock.mock.calls[0]!
		expect(title).toBe('Museo del Prado')
		expect(html).toContain('Madrid Weekend')
		expect(html).toContain('data:image/png;base64,PLACEMAP')

		wrapper.unmount()
	})

	it('loads remaining guide pages when guideHasMore is true and exports GeoJSON', async () => {
		listPlacesMock.mockResolvedValueOnce({
			items: [makePlace('p2', 'Retiro Park')],
			hiddenNoTravel: 0,
		})

		const wrapper = mount(PlaceExportDialog, {
			attachTo: document.body,
			props: {
				open: true,
				mode: 'guide',
				guideTitle: 'Madrid Guide',
				guideDescription: 'Weekend highlights',
				guideFilter: { collection: 'c1' },
				guidePlaces: [makePlace('p1', 'Museo del Prado')],
				guideHasMore: true,
			},
		})

		await flushPromises()

		expect(listPlacesMock).toHaveBeenCalledWith({ collection: 'c1' }, 200, 1)
		expect(document.body.textContent).toContain('2 places')

		const geoRadio = document.querySelector<HTMLInputElement>('input[type="radio"][value="geojson"]')
		geoRadio!.click()
		await flushPromises()

		buttonNamed('Download GeoJSON')!.click()
		await flushPromises()

		expect(downloadTextFileMock).toHaveBeenCalledTimes(1)
		const [content, filename, mime] = downloadTextFileMock.mock.calls[0] as [string, string, string]
		expect(filename).toBe('madrid-guide.geojson')
		expect(mime).toContain('application/geo+json')
		const parsed = JSON.parse(content) as { features: Array<{ properties: { name: string } }> }
		expect(parsed.features.map((f) => f.properties.name)).toEqual(['Museo del Prado', 'Retiro Park'])

		wrapper.unmount()
	})

	it('exports single place as Markdown, Offline HTML and GeoJSON, and guide as HTML and PDF', async () => {
		for (const [format, btnLabel, expectedExt] of [
			['markdown', 'Download Markdown', '.md'],
			['html', 'Download HTML', '.html'],
			['geojson', 'Download GeoJSON', '.geojson'],
		] as const) {
			downloadTextFileMock.mockReset()
			const wrapper = mount(PlaceExportDialog, {
				attachTo: document.body,
				props: {
					open: true,
					mode: 'place',
					place: makePlace('p1', 'Museo del Prado'),
				},
			})
			await flushPromises()
			document.querySelector<HTMLInputElement>(`input[type="radio"][value="${format}"]`)!.click()
			await flushPromises()
			buttonNamed(btnLabel)!.click()
			await flushPromises()
			expect(downloadTextFileMock).toHaveBeenCalledTimes(1)
			expect((downloadTextFileMock.mock.calls[0] as [string, string])[1]).toMatch(new RegExp(`\\${expectedExt}$`))
			wrapper.unmount()
		}

		// Guide Markdown + HTML + PDF
		for (const format of ['markdown', 'html', 'pdf'] as const) {
			downloadTextFileMock.mockReset()
			printHtmlDossierMock.mockReset().mockResolvedValue()
			const wrapper = mount(PlaceExportDialog, {
				attachTo: document.body,
				props: {
					open: true,
					mode: 'guide',
					guideTitle: 'Madrid Guide',
					guidePlaces: [makePlace('p1', 'Museo del Prado')],
					guideHasMore: false,
				},
			})
			await flushPromises()
			document.querySelector<HTMLInputElement>(`input[type="radio"][value="${format}"]`)!.click()
			await flushPromises()
			const label = format === 'pdf' ? 'Print / Save as PDF' : (format === 'html' ? 'Download HTML' : 'Download Markdown')
			buttonNamed(label)!.click()
			await flushPromises()
			if (format === 'pdf') {
				expect(printHtmlDossierMock).toHaveBeenCalledTimes(1)
			} else {
				expect(downloadTextFileMock).toHaveBeenCalledTimes(1)
			}
			wrapper.unmount()
		}
	})

	it('blocks guide export on pagination failure and allows retrying to load all pages', async () => {
		listPlacesMock
			.mockRejectedValueOnce(new Error('network error'))
			.mockResolvedValueOnce({ items: [makePlace('p2', 'Retiro Park')], hiddenNoTravel: 0 })

		const wrapper = mount(PlaceExportDialog, {
			attachTo: document.body,
			props: {
				open: true,
				mode: 'guide',
				guideTitle: 'Madrid Guide',
				guideFilter: { collection: 'c1' },
				guidePlaces: [makePlace('p1', 'Museo del Prado')],
				guideHasMore: true,
			},
		})

		await flushPromises()

		expect(document.body.textContent).toContain('Could not load every place in this collection')
		expect(buttonNamed('Print / Save as PDF')!.disabled).toBe(true)

		buttonNamed('Retry loading')!.click()
		await flushPromises()

		expect(document.body.textContent).not.toContain('Could not load every place in this collection')
		expect(document.body.textContent).toContain('2 places')
		expect(buttonNamed('Print / Save as PDF')!.disabled).toBe(false)

		wrapper.unmount()
	})

	it('shows map capture retry for single place when capture fails initially', async () => {
		const captureMock = vi.fn<() => Promise<string | null>>()
			.mockResolvedValueOnce(null)
			.mockResolvedValueOnce('data:image/png;base64,PLACE_MAP_OK')

		const wrapper = mount(PlaceExportDialog, {
			attachTo: document.body,
			props: {
				open: true,
				mode: 'place',
				place: makePlace('p1', 'Museo del Prado'),
				hasMap: true,
				captureMapImage: captureMock,
			},
		})

		await flushPromises()
		expect(document.body.textContent).toContain('Could not capture the map image')
		buttonNamed('Retry map capture')!.click()
		await flushPromises()
		expect(document.body.textContent).not.toContain('Could not capture the map image')

		buttonNamed('Print / Save as PDF')!.click()
		await flushPromises()
		expect(printHtmlDossierMock.mock.calls[0]?.[0]).toContain('data:image/png;base64,PLACE_MAP_OK')

		wrapper.unmount()
	})
})
