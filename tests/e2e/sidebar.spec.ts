/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { login, tripbookApi } from './support/nextcloud.ts'
import { openMap, seedPlace } from './support/places.ts'

// Unique, so a leftover of an aborted run cannot satisfy the assertions and the search isolates the test place.
const NAME = `Sidebar smoke ${Date.now()}`

let api: APIRequestContext | undefined
let placeId: string | undefined

test.beforeAll(async ({ baseURL }) => {
	api = await tripbookApi(baseURL ?? '')
	placeId = await seedPlace(api, NAME, 40.4168, -3.7038)
})

test.afterAll(async () => {
	if (placeId !== undefined) {
		await api?.delete(`places/${placeId}`)
	}
	await api?.dispose()
})

test('a place opened from the grid shows in the sidebar, and closing returns to the grid', async ({ page }) => {
	await login(page)
	await page.goto(`/index.php/apps/tripbook/?search=${encodeURIComponent(NAME)}`, { waitUntil: 'domcontentloaded' })

	await page.getByRole('link', { name: new RegExp(NAME) }).click()

	const sidebar = page.getByRole('complementary')
	await expect(sidebar.getByRole('heading', { name: NAME })).toBeVisible()
	// The keyboard continues in the sidebar that has just opened.
	await expect(sidebar.getByRole('heading', { name: NAME })).toBeFocused()
	await sidebar.getByRole('button', { name: 'Close sidebar' }).click()
	await expect(sidebar).toBeHidden()
	await expect(page).toHaveURL(/\/tripbook\/\?.*search=/)
	await expect(page.getByRole('link', { name: new RegExp(NAME) })).toBeVisible()
})

test('a place opened from the map shows in the sidebar, and closing returns to the map', async ({ page }) => {
	await login(page)
	await openMap(page, NAME)
	const canvas = page.locator('canvas.maplibregl-canvas')
	await expect(page).toHaveURL(/lat=.*&lon=.*&z=/)

	await canvas.click()

	const sidebar = page.getByRole('complementary')
	await expect(page).toHaveURL(/\/map\/place\//)
	await expect(sidebar.getByRole('heading', { name: NAME })).toBeVisible()
	await sidebar.getByRole('button', { name: 'Close sidebar' }).click()
	await expect(sidebar).toBeHidden()
	await expect(page).toHaveURL(/\/map\?.*search=/)
	await expect(canvas).toBeVisible()
})
