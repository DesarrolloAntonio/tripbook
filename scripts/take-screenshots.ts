/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/*
 * Takes the screenshots of the README (docs/screenshots/) of a Nextcloud whose Tripbook holds the
 * demo data of scripts/seed-demo.php, at 1440 x 900: in the light theme, and the grid also in the
 * dark one (Nextcloud's default theme follows the color scheme of the browser).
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

import { chromium } from '@playwright/test'
import { mkdirSync } from 'node:fs'
import { dirname, join } from 'node:path'
import process from 'node:process'
import { fileURLToPath } from 'node:url'
import { distanceInMeters } from '../src/utils/geo.ts'
import { login, tripbookApi } from '../tests/e2e/support/nextcloud.ts'
import { computeAllDriveTimes, routeThrough, startRoutingStub } from '../tests/e2e/support/routing.ts'

const OUTPUT_DIRECTORY = join(dirname(fileURLToPath(import.meta.url)), '..', 'docs', 'screenshots')
const VIEWPORT = { width: 1440, height: 900 }
const APP_PATH = '/index.php/apps/tripbook'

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
	await page.getByRole('link', { name: /Neuschwanstein Castle/ }).waitFor()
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
	await page.getByRole('link', { name: /Neuschwanstein Castle/ }).click()
	await page.getByRole('complementary').getByRole('heading', { name: 'Neuschwanstein Castle' }).waitFor()
	await waitForVisibleImages(page)
	await waitForMap(page)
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

async function openSession(browser: Browser, baseURL: string, colorScheme: 'light' | 'dark'): Promise<Page> {
	const page = await browser.newPage({ baseURL, viewport: VIEWPORT, colorScheme })
	page.setDefaultTimeout(SLOW_SERVER_TIMEOUT_MS)
	await login(page)
	return page
}

async function main(): Promise<void> {
	const baseURL = process.argv[2] ?? 'http://localhost:8089'
	mkdirSync(OUTPUT_DIRECTORY, { recursive: true })
	await computePlausibleDriveTimes(baseURL)
	const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH })
	try {
		const light = await openSession(browser, baseURL, 'light')
		await captureGrid(light, 'grid')
		await captureMap(light)
		await captureSidebar(light)
		await captureForm(light)
		await light.close()
		const dark = await openSession(browser, baseURL, 'dark')
		await captureGrid(dark, 'grid-dark')
	} finally {
		await browser.close()
	}
}

await main()
