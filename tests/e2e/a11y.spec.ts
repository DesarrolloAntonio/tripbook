/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { expectAccessible } from './support/accessibility.ts'
import { login, openApp, tripbookApi } from './support/nextcloud.ts'
import { seedPlace, stubMapStyle } from './support/places.ts'

// Unique, so a leftover of an aborted run cannot satisfy the assertions and the search isolates the test place.
const NAME = `Accessible place ${Date.now()}`

const APP = '#content'
const DIALOG = '[role="dialog"]'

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

test.beforeEach(async ({ page }) => {
	await stubMapStyle(page)
	await login(page)
})

test('the places grid has no serious accessibility violations', async ({ page }) => {
	await page.goto(`/index.php/apps/tripbook/?search=${encodeURIComponent(NAME)}`, { waitUntil: 'domcontentloaded' })
	await expect(page.getByRole('link', { name: new RegExp(NAME) })).toBeVisible()

	await expectAccessible(page, APP)
})

test('the place sidebar has no serious accessibility violations', async ({ page }) => {
	await page.goto(`/index.php/apps/tripbook/place/${placeId}`, { waitUntil: 'domcontentloaded' })
	await expect(page.getByRole('complementary').getByRole('heading', { name: NAME })).toBeVisible()

	await expectAccessible(page, APP)
})

test('the place form has no serious accessibility violations', async ({ page }) => {
	await openApp(page)
	await page.getByRole('button', { name: 'New place' }).click()
	await expect(page.getByRole('form', { name: 'New place' })).toBeVisible()

	await expectAccessible(page, DIALOG)
})

test('the settings dialog has no serious accessibility violations', async ({ page }) => {
	await openApp(page)
	await page.getByRole('navigation', { name: 'Places' }).getByText('Settings', { exact: true }).click()
	await expect(page.getByRole('dialog', { name: 'Tripbook settings' })).toBeVisible()

	await expectAccessible(page, DIALOG)
})
