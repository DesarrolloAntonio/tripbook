/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { login, openApp, tripbookApi } from './support/nextcloud.ts'

// Unique, so a leftover of an aborted run cannot satisfy the assertions.
const PLACE_NAME = `Shell smoke test place ${Date.now()}`

let api: APIRequestContext | undefined
let placeId: string | undefined

test.beforeAll(async ({ baseURL }) => {
	api = await tripbookApi(baseURL ?? '')
	const created = await api.post('places', { data: { name: PLACE_NAME, category: 'hotel', status: 'visited' } })
	expect(created.status()).toBe(201)
	placeId = (await created.json()).ocs.data.id
})

test.afterAll(async () => {
	if (placeId !== undefined) {
		await api?.delete(`places/${placeId}`)
	}
	await api?.dispose()
})

test('the navigation renders with counters', async ({ page }) => {
	await login(page)
	await openApp(page)

	const navigation = page.getByRole('navigation', { name: 'Places' })
	await expect(navigation.getByRole('button', { name: 'New place' })).toBeVisible()
	for (const name of ['All places', 'Visited', 'Hotels']) {
		await expect(navigation.getByRole('link', { name }).locator('..')).toContainText(/\d+/)
	}
	await expect(navigation.getByRole('link', { name: 'Map' })).toBeVisible()
	await expect(page.getByRole('listitem').filter({ hasText: PLACE_NAME })).toBeVisible()
})
