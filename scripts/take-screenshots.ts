/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/*
 * Takes the screenshots of the README (docs/screenshots/) of a Nextcloud whose Tripbook holds the
 * demo data of scripts/seed-demo.php, in the light theme at 1440 x 900.
 *
 *   node scripts/take-screenshots.ts [nextcloud-url]     (default http://localhost:8089)
 *
 * The account is NC_USER / NC_PASS (default admin / admin); CHROMIUM_PATH selects a system Chromium.
 * The map loads its tiles from the configured style, so this needs access to it.
 */

import type { Page } from '@playwright/test'

import { chromium } from '@playwright/test'
import { mkdirSync } from 'node:fs'
import { dirname, join } from 'node:path'
import process from 'node:process'
import { fileURLToPath } from 'node:url'
import { login } from '../tests/e2e/support/nextcloud.ts'

const OUTPUT_DIRECTORY = join(dirname(fileURLToPath(import.meta.url)), '..', 'docs', 'screenshots')
const VIEWPORT = { width: 1440, height: 900 }
const APP_PATH = '/index.php/apps/tripbook'

/** Time for the map to draw the tiles it has fetched. */
const MAP_SETTLE_MS = 8000

/** PHP's built-in server answers one request at a time: pages and cover photos take a while. */
const SLOW_SERVER_TIMEOUT_MS = 120_000

/** A place the demo data does not have, to show a filled form. */
const NEW_PLACE = { name: 'Mont-Saint-Michel', coordinates: '48.6361, -1.5115', location: 'Normandy, France' }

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

async function capture(page: Page, name: string): Promise<void> {
	await page.screenshot({ path: join(OUTPUT_DIRECTORY, `${name}.png`) })
}

async function captureGrid(page: Page): Promise<void> {
	// Nearest first: the farthest places have no sensible drive time.
	await open(page, '/?sort=travel')
	await page.getByRole('link', { name: /Eiffel Tower/ }).waitFor()
	await waitForVisibleImages(page)
	await capture(page, 'grid')
}

async function waitForMap(page: Page): Promise<void> {
	await page.locator('canvas.maplibregl-canvas').first().waitFor()
	await page.waitForTimeout(MAP_SETTLE_MS)
}

async function captureMap(page: Page): Promise<void> {
	await open(page, '/map')
	await waitForMap(page)
	await capture(page, 'map')
}

async function captureSidebar(page: Page): Promise<void> {
	await open(page, '/')
	await page.getByRole('link', { name: /Eiffel Tower/ }).click()
	await page.getByRole('complementary').getByRole('heading', { name: 'Eiffel Tower' }).waitFor()
	await waitForVisibleImages(page)
	await waitForMap(page)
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

async function main(): Promise<void> {
	const baseURL = process.argv[2] ?? 'http://localhost:8089'
	mkdirSync(OUTPUT_DIRECTORY, { recursive: true })
	const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH })
	try {
		const page = await browser.newPage({ baseURL, viewport: VIEWPORT, colorScheme: 'light' })
		page.setDefaultTimeout(SLOW_SERVER_TIMEOUT_MS)
		await login(page)
		await captureGrid(page)
		await captureMap(page)
		await captureSidebar(page)
		await captureForm(page)
	} finally {
		await browser.close()
	}
}

await main()
