/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/*
 * Takes the screenshots of the README and App Store listing (docs/screenshots/) of a Nextcloud
 * whose Tripbook holds the demo data of scripts/seed-demo.php, at 1440 x 900: in the light theme,
 * plus the trip photo timeline (trip-photos.png) in the dark theme.
 *
 *   node scripts/take-screenshots.ts [nextcloud-url]     (default http://localhost:8089)
 *
 * The account is NC_USER / NC_PASS (default admin / admin); CHROMIUM_PATH selects a system Chromium.
 * The map loads its tiles from the configured style, so this needs access to it. Drive times
 * come from a local routing stub with plausible values (the install must be local: it is
 * configured with occ).
 */

import type { Browser, Page } from '@playwright/test'
import type { LatLon } from '../src/utils/geo.ts'
import type { StubRoute } from '../tests/e2e/support/routing.ts'

import { chromium, request } from '@playwright/test'
import { mkdirSync } from 'node:fs'
import { dirname, join } from 'node:path'
import process from 'node:process'
import { fileURLToPath } from 'node:url'
import { distanceInMeters } from '../src/utils/geo.ts'
import { login, occ, PASSWORD, tripbookApi, USER } from '../tests/e2e/support/nextcloud.ts'
import { computeAllDriveTimes, routeThrough, startRoutingStub } from '../tests/e2e/support/routing.ts'
import { composeHero } from './compose-hero.ts'

const OUTPUT_DIRECTORY = join(dirname(fileURLToPath(import.meta.url)), '..', 'docs', 'screenshots')
const VIEWPORT = { width: 1440, height: 900 }
const APP_PATH = '/index.php/apps/tripbook'
const DASHBOARD_PATH = '/index.php/apps/dashboard/'
const FEATURED_TRIP_NAME = 'Alpine Lakes & Castles'
const DASHBOARD_WIDGETS = 'tripbook_trips,tripbook'

/** Neuschwanstein Castle (from scripts/seed-demo.php): the map is centered on it, so that the middle of the map is the place to hover. */
const MAP_FOCUS = { lat: 47.5576, lon: 10.7498, zoom: 7 }

/** Time for the map to draw the tiles it has fetched. */
const MAP_SETTLE_MS = 8000

/** PHP's built-in server answers one request at a time: pages and cover photos take a while. */
const SLOW_SERVER_TIMEOUT_MS = 120_000

/** A place the demo data does not have, to show a filled form. */
const NEW_PLACE = { name: 'Matterhorn', coordinates: '45.9763, 7.6586', location: 'Zermatt, Switzerland' }

/** Roads wind: a drive is about this much longer than the straight line. */
const ROAD_DETOUR = 1.3

/** 80 km/h, an average over motorways and country roads. */
const AVERAGE_SPEED_METERS_PER_SECOND = 80 / 3.6

function plausibleDrive(from: LatLon, to: LatLon): StubRoute {
	const distance = distanceInMeters(from, to) * ROAD_DETOUR
	return { distance, duration: distance / AVERAGE_SPEED_METERS_PER_SECOND }
}

/** Recalculates every drive time of the account through a routing stub with plausible values. */
async function computePlausibleDriveTimes(baseURL: string): Promise<void> {
	const stub = await startRoutingStub(plausibleDrive)
	const restoreRouting = await routeThrough(stub)
	const api = await tripbookApi(baseURL)
	try {
		const { home } = (await (await api.get('settings')).json()).ocs.data
		if (home === null) {
			throw new Error('The account has no home: run scripts/seed-demo.php first')
		}
		// Moving the home queues the recalculation of all drive times.
		await api.put('settings', { data: { home: null } })
		await api.put('settings', { data: { home } })
		await computeAllDriveTimes()
	} finally {
		await api.dispose()
		await restoreRouting()
		await stub.stop()
	}
}

async function open(page: Page, path: string): Promise<void> {
	await page.goto(`${APP_PATH}${path}`, { waitUntil: 'networkidle' })
}

/** The cover photos in view are lazy and served by PHP one at a time: wait until they are drawn. */
async function waitForVisibleImages(page: Page): Promise<void> {
	await page.waitForFunction(() => Array.from(document.images)
		.filter((image) => {
			const { top, bottom, width } = image.getBoundingClientRect()
			return width > 0 && bottom > 0 && top < window.innerHeight
		})
		.every((image) => image.complete))
}

/** Without the focus ring of the last control used. */
async function capture(page: Page, name: string): Promise<void> {
	await page.evaluate(() => {
		if (document.activeElement instanceof HTMLElement) {
			document.activeElement.blur()
		}
	})
	await page.screenshot({ path: join(OUTPUT_DIRECTORY, `${name}.png`) })
}

async function captureGrid(page: Page, name: string): Promise<void> {
	await open(page, '/?sort=travel')
	await page.getByRole('list', { name: 'Places' }).getByRole('link', { name: /Neuschwanstein Castle/ }).waitFor()
	await waitForVisibleImages(page)
	await capture(page, name)
}

async function waitForMap(page: Page): Promise<void> {
	await page.locator('canvas.maplibregl-canvas').first().waitFor()
	await page.waitForTimeout(MAP_SETTLE_MS)
}

async function captureMap(page: Page): Promise<void> {
	await open(page, `/map?lat=${MAP_FOCUS.lat}&lon=${MAP_FOCUS.lon}&z=${MAP_FOCUS.zoom}`)
	await waitForMap(page)
	const canvas = await page.locator('canvas.maplibregl-canvas').first().boundingBox()
	if (canvas === null) {
		throw new Error('The map has no canvas to hover')
	}
	await page.mouse.move(canvas.x + canvas.width / 2, canvas.y + canvas.height / 2)
	await page.locator('.map-popup img').waitFor()
	await waitForVisibleImages(page)
	await capture(page, 'map')
}

async function captureSidebar(page: Page): Promise<void> {
	await open(page, '/')
	await page.getByRole('list', { name: 'Places' }).getByRole('link', { name: /Neuschwanstein Castle/ }).click()
	await page.getByRole('complementary').getByRole('heading', { name: 'Neuschwanstein Castle' }).waitFor()
	await waitForVisibleImages(page)
	await waitForMap(page)
	// Clicking a card below the fold scrolls the main pane slightly; reset it so "Sort by" stays unclipped.
	await page.evaluate(() => {
		window.scrollTo(0, 0)
		for (const el of document.querySelectorAll('#app-content-vue, .app-content, main')) {
			if (el.scrollTop > 0) {
				el.scrollTop = 0
			}
		}
	})
	// The click left the pointer over a card, which would show its hover ring.
	await page.mouse.move(0, 0)
	await capture(page, 'sidebar')
}

async function captureForm(page: Page): Promise<void> {
	await open(page, '/')
	await page.getByRole('button', { name: 'New place' }).click()
	const form = page.getByRole('form', { name: 'New place' })
	await form.getByRole('textbox', { name: 'Name' }).fill(NEW_PLACE.name)
	await form.getByRole('textbox', { name: 'Coordinates (latitude, longitude)' }).fill(NEW_PLACE.coordinates)
	await form.getByRole('textbox', { name: 'Address or area' }).fill(NEW_PLACE.location)
	await waitForMap(page)
	await capture(page, 'form')
}

interface FeaturedTrip {
	id: string
	sharePath: string
}

/** Finds the featured demo trip and its public share path (created by scripts/seed-demo.php). */
async function featuredTrip(baseURL: string): Promise<FeaturedTrip> {
	const api = await tripbookApi(baseURL)
	try {
		const trips: Array<{ id: string, name: string }> = (await (await api.get('trips')).json()).ocs.data
		const match = trips.find((trip) => trip.name === FEATURED_TRIP_NAME)
		if (match === undefined) {
			throw new Error(`Demo trip "${FEATURED_TRIP_NAME}" not found: run scripts/seed-demo.php first`)
		}
		const share: { url?: string } | null = (await (await api.get(`trips/${match.id}/share`)).json()).ocs.data
		if (share === null || typeof share.url !== 'string') {
			throw new Error(`Demo trip "${FEATURED_TRIP_NAME}" has no public share link: run scripts/seed-demo.php first`)
		}
		return { id: match.id, sharePath: new URL(share.url).pathname }
	} finally {
		await api.dispose()
	}
}

async function captureTripsGalleryAndMap(page: Page): Promise<void> {
	await open(page, '/trips')
	await page.locator('article.trip-card', { hasText: FEATURED_TRIP_NAME }).waitFor()
	await waitForVisibleImages(page)
	await page.mouse.move(0, 0)
	await capture(page, 'trips')

	await page.getByRole('group', { name: 'View mode' }).getByRole('button', { name: 'Map' }).click()
	await page.locator('.trips-overview-map canvas.maplibregl-canvas').waitFor()
	await page.getByText(/\d+ trips? on map/).waitFor()
	await waitForMap(page)
	await page.mouse.move(0, 0)
	await capture(page, 'trips-map')
}

async function captureTrip(page: Page, tripId: string): Promise<void> {
	await open(page, `/trip/${tripId}`)
	await page.getByRole('heading', { level: 2, name: FEATURED_TRIP_NAME }).waitFor()
	await page.locator('.trip-stop').first().waitFor()
	await page.locator('canvas.maplibregl-canvas').first().waitFor()
	// Scroll cleanly to the trip title so the title, figures, notes, day bar, default-framed road
	// map and Day 1 heading all appear cleanly with Nextcloud's navigation toggle in the left gutter.
	await page.evaluate(() => {
		const scroller = document.querySelector<HTMLElement>('#app-content-vue')
		const title = document.querySelector<HTMLElement>('.trip-header__title')
		if (scroller !== null && title !== null) {
			const offset = title.getBoundingClientRect().top - scroller.getBoundingClientRect().top
			scroller.scrollTop = Math.max(0, scroller.scrollTop + offset - 12)
		}
	})
	await waitForMap(page)
	await waitForVisibleImages(page)
	await page.mouse.move(0, 0)
	await capture(page, 'trip')
}

async function capturePublicTrip(browser: Browser, baseURL: string, sharePath: string): Promise<void> {
	const context = await browser.newContext({ baseURL, viewport: VIEWPORT, colorScheme: 'light', locale: 'en-US' })
	try {
		const page = await context.newPage()
		page.setDefaultTimeout(SLOW_SERVER_TIMEOUT_MS)
		await page.goto(sharePath, { waitUntil: 'networkidle' })
		await page.locator('main').getByRole('heading', { level: 1, name: FEATURED_TRIP_NAME }).waitFor()
		await page.locator('canvas.maplibregl-canvas').first().waitFor()
		// Scroll cleanly past the cover to the trip heading so the title, actions, notes and full map sit above Nextcloud's footer.
		await page.locator('main').getByRole('heading', { level: 1, name: FEATURED_TRIP_NAME }).evaluate((element) => {
			const top = element.getBoundingClientRect().top + window.scrollY - 8
			window.scrollTo(0, Math.max(0, top))
		})
		await waitForMap(page)
		await waitForVisibleImages(page)
		await page.mouse.move(0, 0)
		await capture(page, 'trip-public')
	} finally {
		await context.close()
	}
}

async function captureTripPhotos(browser: Browser, baseURL: string, tripId: string): Promise<void> {
	const previous = (await occ('user:setting', USER, 'theming', 'enabled-themes').catch(() => '')).trim()
	await occ('user:setting', USER, 'theming', 'enabled-themes', '["dark"]')
	try {
		const page = await openSession(browser, baseURL, 'dark')
		try {
			await open(page, `/trip/${tripId}`)
			await page.getByRole('heading', { level: 2, name: FEATURED_TRIP_NAME }).waitFor()
			await page.locator('.trip-photo-grid__more').first().waitFor()
			// Scroll cleanly to Day 1 right below the sticky day bar so Day 1 (with its full row and
			// "+N Show all" tile) and the start of Day 2 (with its photo row) fit without sliced text.
			await page.evaluate(() => {
				const scroller = document.querySelector<HTMLElement>('#app-content-vue')
				const dayBar = document.querySelector<HTMLElement>('.trip-day-bar')
				const firstDay = document.querySelector<HTMLElement>('.trip-days__day')
				if (scroller !== null && firstDay !== null) {
					const barHeight = dayBar?.getBoundingClientRect().height ?? 0
					const offset = firstDay.getBoundingClientRect().top - scroller.getBoundingClientRect().top
					scroller.scrollTop = Math.max(0, scroller.scrollTop + offset - barHeight - 12)
				}
			})
			await waitForVisibleImages(page)
			await page.mouse.move(0, 0)
			await capture(page, 'trip-photos')
		} finally {
			await page.close()
		}
	} finally {
		if (previous === '') {
			await occ('user:setting', USER, 'theming', 'enabled-themes', '--delete').catch(() => {})
		} else {
			await occ('user:setting', USER, 'theming', 'enabled-themes', previous).catch(() => {})
		}
	}
}

async function captureDashboard(page: Page): Promise<void> {
	const previous = (await occ('user:setting', USER, 'dashboard', 'layout').catch(() => '')).trim()
	await occ('user:setting', USER, 'dashboard', 'layout', DASHBOARD_WIDGETS)
	try {
		await page.goto(DASHBOARD_PATH, { waitUntil: 'networkidle' })
		await page.getByRole('heading', { name: 'Trips' }).waitFor()
		await page.getByRole('heading', { name: 'Places to visit' }).waitFor()
		await page.getByText(FEATURED_TRIP_NAME).waitFor()
		await page.getByText('Mont-Saint-Michel').waitFor()
		// Dashboard widget thumbnails preload asynchronously before replacing the placeholder icon.
		await page.waitForLoadState('networkidle')
		await page.waitForFunction(() => Array.from(document.querySelectorAll('.icon-file')).length === 0)
		await waitForVisibleImages(page)
		await page.mouse.move(0, 0)
		await capture(page, 'dashboard')
	} finally {
		if (previous === '') {
			await occ('user:setting', USER, 'dashboard', 'layout', '--delete').catch(() => {})
		} else {
			await occ('user:setting', USER, 'dashboard', 'layout', previous).catch(() => {})
		}
	}
}

async function openSession(browser: Browser, baseURL: string, colorScheme: 'light' | 'dark'): Promise<Page> {
	const page = await browser.newPage({ baseURL, viewport: VIEWPORT, colorScheme, locale: 'en-US' })
	page.setDefaultTimeout(SLOW_SERVER_TIMEOUT_MS)
	await login(page)
	return page
}

async function withEnglishLocale<T>(run: () => Promise<T>): Promise<T> {
	const previousLang = (await occ('user:setting', USER, 'core', 'lang').catch(() => '')).trim()
	const previousLocale = (await occ('user:setting', USER, 'core', 'locale').catch(() => '')).trim()
	await occ('user:setting', USER, 'core', 'lang', 'en')
	await occ('user:setting', USER, 'core', 'locale', 'en_US')
	try {
		return await run()
	} finally {
		if (previousLang === '') {
			await occ('user:setting', USER, 'core', 'lang', '--delete').catch(() => {})
		} else {
			await occ('user:setting', USER, 'core', 'lang', previousLang).catch(() => {})
		}
		if (previousLocale === '') {
			await occ('user:setting', USER, 'core', 'locale', '--delete').catch(() => {})
		} else {
			await occ('user:setting', USER, 'core', 'locale', previousLocale).catch(() => {})
		}
	}
}

/** Resets the demo account's Nextcloud user status to online with no status message or icon. */
async function resetUserStatus(baseURL: string): Promise<void> {
	const api = await request.newContext({
		baseURL: `${baseURL}/ocs/v2.php/apps/user_status/api/v1/`,
		httpCredentials: { username: USER, password: PASSWORD, send: 'always' },
		extraHTTPHeaders: { 'OCS-APIRequest': 'true', Accept: 'application/json' },
	})
	try {
		await api.delete('user_status/message')
		await api.put('user_status/status', { data: { statusType: 'online' } })
	} finally {
		await api.dispose()
	}
}

async function main(): Promise<void> {
	const baseURL = process.argv[2] ?? 'http://localhost:8089'
	mkdirSync(OUTPUT_DIRECTORY, { recursive: true })
	await computePlausibleDriveTimes(baseURL)
	await resetUserStatus(baseURL)
	const demoTrip = await featuredTrip(baseURL)
	await withEnglishLocale(async () => {
		const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH })
		try {
			const light = await openSession(browser, baseURL, 'light')
			await captureTripsGalleryAndMap(light)
			await captureTrip(light, demoTrip.id)
			await captureDashboard(light)
			await captureGrid(light, 'grid')
			await captureMap(light)
			await captureSidebar(light)
			await captureForm(light)
			await light.close()
			await capturePublicTrip(browser, baseURL, demoTrip.sharePath)
			await captureTripPhotos(browser, baseURL, demoTrip.id)
			await composeHero(browser)
		} finally {
			await browser.close()
		}
	})
}

await main()
