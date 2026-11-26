/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { login, tripbookApi } from './support/nextcloud.ts'
import { openMap, seedPlace } from './support/places.ts'

// Unique, so a leftover of an aborted run cannot satisfy the assertions and the search isolates the test places.
const RUN = Date.now()
const SEARCH = `Map smoke ${RUN}`
const CLUSTER_ZOOM = 4

let api: APIRequestContext | undefined
const placeIds: string[] = []

function client(): APIRequestContext {
	if (api === undefined) {
		throw new Error('The API client is created in beforeAll')
	}
	return api
}

test.beforeAll(async ({ baseURL }) => {
	api = await tripbookApi(baseURL ?? '')
	// Two places a few hundred meters apart.
	placeIds.push(await seedPlace(client(), `${SEARCH} A`, 40.4168, -3.7038))
	placeIds.push(await seedPlace(client(), `${SEARCH} B`, 40.4190, -3.7010))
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

	await expect(page).toHaveURL(/\/map\/place\//)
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
