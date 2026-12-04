/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { login, openApp, tripbookApi } from './support/nextcloud.ts'
import { stubMapStyle } from './support/places.ts'

// Unique, so a leftover of an aborted run cannot satisfy the assertions.
const NAME = `Created tower ${Date.now()}`

/** What the geocoder answers, so that no request leaves for Nominatim. */
const GEOCODE_RESULTS = [{ lat: 48.8584, lon: 2.2945, label: `${NAME}, Champ de Mars, Paris, France` }]

let api: APIRequestContext | undefined

test.beforeAll(async ({ baseURL }) => {
	api = await tripbookApi(baseURL ?? '')
})

test.afterAll(async () => {
	const found = await api?.get('places', { params: { search: NAME } })
	const places: Array<{ id: string }> = found?.ok() ? (await found.json()).ocs.data : []
	for (const place of places) {
		await api?.delete(`places/${place.id}`)
	}
	await api?.dispose()
})

test('a place created from a search result opens in the sidebar and shows in the grid', async ({ page }) => {
	await page.route(/\/api\/v1\/geocode/, (route) => route.fulfill({ json: { ocs: { meta: { status: 'ok', statuscode: 200 }, data: GEOCODE_RESULTS } } }))
	await stubMapStyle(page)
	await login(page)
	await openApp(page)

	await page.getByRole('button', { name: 'New place' }).click()
	const form = page.getByRole('form', { name: 'New place' })
	const search = form.getByRole('combobox', { name: 'Search for a place or an address' })
	await search.fill('Created tower')
	// The test instance uses the public geocoder, which is only asked on Enter.
	await search.press('Enter')
	await page.getByRole('option', { name: new RegExp(NAME) }).click()
	await expect(form.getByRole('textbox', { name: 'Name' })).toHaveValue(NAME)
	await form.getByRole('button', { name: 'Create', exact: true }).click()

	await expect(page).toHaveURL(/\/place\/[^/]+$/)
	await expect(page.getByRole('complementary').getByRole('heading', { name: NAME })).toBeVisible()
	await expect(page.getByRole('link', { name: new RegExp(NAME) })).toBeVisible()
})
