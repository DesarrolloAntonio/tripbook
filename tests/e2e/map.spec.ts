/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { login, tripbookApi } from './support/nextcloud.ts'

// Unique, so a leftover of an aborted run cannot satisfy the assertions and the search isolates the test places.
const RUN = Date.now()
const SEARCH = `Map smoke ${RUN}`
const CLUSTER_ZOOM = 4

/** A style without tiles: the test needs the map's own layers, not a tile server. */
const EMPTY_STYLE = { version: 8, sources: {}, layers: [] }

let api: APIRequestContext | undefined
const placeIds: string[] = []

function client(): APIRequestContext {
	if (api === undefined) {
		throw new Error('The API client is created in beforeAll')
	}
	return api
}

async function seedPlace(name: string, latitude: number, longitude: number): Promise<void> {
	const created = await client().post('places', { data: { name: `${SEARCH} ${name}`, latitude, longitude } })
	expect(created.status()).toBe(201)
	placeIds.push((await created.json()).ocs.data.id)
}

/** Opens the map with the given query; the style request is answered locally. */
async function openMap(page: Page, search: string, position = ''): Promise<void> {
	await page.route(/\/styles\//, (route) => route.fulfill({ json: EMPTY_STYLE }))
	await page.goto(`/index.php/apps/tripbook/map?search=${encodeURIComponent(search)}${position}`, { waitUntil: 'domcontentloaded' })
}

test.beforeAll(async ({ baseURL }) => {
	api = await tripbookApi(baseURL ?? '')
	// Two places a few hundred meters apart.
	await seedPlace('A', 40.4168, -3.7038)
	await seedPlace('B', 40.4190, -3.7010)
})

test.afterAll(async () => {
	for (const id of placeIds) {
		await api?.delete(`places/${id}`)
	}
	await api?.dispose()
})

test('a click on a place opens it', async ({ page }) => {
	await login(page)
	// A lone place is fitted to the middle of the view.
	await openMap(page, `${SEARCH} A`)
	const canvas = page.locator('canvas.maplibregl-canvas')
	await expect(canvas).toBeVisible()
	await expect(page).toHaveURL(/lat=.*&lon=.*&z=/)

	await canvas.click()

	await expect(page).toHaveURL(/\/place\//)
})

test('a click on a cluster zooms in', async ({ page }) => {
	await login(page)
	// Both places are within one cluster radius at this zoom, right in the middle.
	await openMap(page, SEARCH, `&lat=40.4179&lon=-3.7024&z=${CLUSTER_ZOOM}`)
	const canvas = page.locator('canvas.maplibregl-canvas')
	await expect(canvas).toBeVisible()

	await canvas.click()

	await expect(page).toHaveURL(new RegExp(`z=(?!${CLUSTER_ZOOM}\\.00)`))
})
