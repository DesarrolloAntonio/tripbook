/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { login, tripbookApi } from './support/nextcloud.ts'
import { seedPlace } from './support/places.ts'
import { solidPng } from './support/png.ts'

// Unique, so a leftover of an aborted run cannot satisfy the assertions and the search isolates the test place.
const NAME = `Photos smoke ${Date.now()}`

const PNG_SIZE = 64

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

test('an uploaded photo can be made the cover and shows in the place card', async ({ page }) => {
	await login(page)
	await page.goto(`/index.php/apps/tripbook/?search=${encodeURIComponent(NAME)}`, { waitUntil: 'domcontentloaded' })
	await page.getByRole('link', { name: new RegExp(NAME) }).click()
	const sidebar = page.getByRole('complementary')
	await sidebar.getByRole('tab', { name: 'Photos' }).click()

	await sidebar.locator('input[type="file"]').setInputFiles({
		name: 'sky.png',
		mimeType: 'image/png',
		buffer: solidPng(PNG_SIZE, [30, 120, 220]),
	})
	await expect(sidebar.locator('.photo-tile__image')).toHaveCount(1)
	await sidebar.getByRole('button', { name: 'Photo actions' }).click()
	await page.getByRole('menuitem', { name: 'Set as cover' }).click()
	await expect(sidebar.locator('.photo-tile__cover-badge')).toBeVisible()

	await sidebar.getByRole('button', { name: 'Close sidebar' }).click()
	await expect(page.getByRole('article').filter({ has: page.getByRole('link', { name: new RegExp(NAME) }) }).locator('img.place-cover')).toHaveAttribute('src', /\/photos\/[^/]+\/preview/)
})
