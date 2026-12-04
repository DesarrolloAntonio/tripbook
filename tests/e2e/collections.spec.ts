/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { login, tripbookApi } from './support/nextcloud.ts'
import { seedPlace } from './support/places.ts'

// Unique, so a leftover of an aborted run cannot satisfy the assertions and the search isolates the test place.
const STAMP = Date.now()
const PLACE = `Collected place ${STAMP}`
const COLLECTION = `Collection ${STAMP}`
const RENAMED = `Renamed collection ${STAMP}`

let api: APIRequestContext | undefined
let placeId: string | undefined
let collectionId: string | undefined

test.beforeAll(async ({ baseURL }) => {
	api = await tripbookApi(baseURL ?? '')
	placeId = await seedPlace(api, PLACE, 40.4168, -3.7038)
	const created = await api.post('collections', { data: { name: COLLECTION } })
	expect(created.status()).toBe(201)
	collectionId = (await created.json()).ocs.data.id
})

test.afterAll(async () => {
	const found = await api?.get('places', { params: { search: STAMP.toString() } })
	const places: Array<{ id: string }> = found?.ok() ? (await found.json()).ocs.data : []
	for (const place of places) {
		await api?.delete(`places/${place.id}`)
	}
	if (collectionId !== undefined) {
		await api?.delete(`collections/${collectionId}`)
	}
	await api?.dispose()
})

test('a place added from its card menu shows in the collection, opens over it and closes back to it', async ({ page }) => {
	await login(page)
	await page.goto(`/index.php/apps/tripbook/?search=${encodeURIComponent(PLACE)}`, { waitUntil: 'domcontentloaded' })

	await page.getByRole('button', { name: `Actions for ${PLACE}` }).click()
	await page.getByRole('menuitemcheckbox', { name: COLLECTION }).check()
	await expect(page.getByRole('menuitemcheckbox', { name: COLLECTION })).toBeChecked()

	await page.goto(`/index.php/apps/tripbook/collection/${collectionId}?search=${encodeURIComponent(PLACE)}`, { waitUntil: 'domcontentloaded' })
	await expect(page.getByRole('heading', { name: COLLECTION })).toBeVisible()
	await page.getByRole('link', { name: new RegExp(PLACE) }).click()

	const sidebar = page.getByRole('complementary')
	await expect(page).toHaveURL(new RegExp(`/collection/${collectionId}/place/${placeId}\\?.*search=`))
	await expect(sidebar.getByRole('heading', { name: PLACE })).toBeVisible()
	await sidebar.getByRole('button', { name: 'Close sidebar' }).click()
	await expect(sidebar).toBeHidden()
	await expect(page).toHaveURL(new RegExp(`/collection/${collectionId}\\?.*search=`))
	await expect(page.getByRole('link', { name: new RegExp(PLACE) })).toBeVisible()
})

test('a collection is renamed inline and a new place from it starts in it', async ({ page }) => {
	await login(page)
	await page.goto(`/index.php/apps/tripbook/collection/${collectionId}`, { waitUntil: 'domcontentloaded' })

	await page.getByRole('button', { name: 'Edit Collection name' }).click()
	await page.getByRole('textbox', { name: 'Collection name' }).fill(RENAMED)
	await page.getByRole('button', { name: 'Save' }).click()
	await expect(page.getByRole('heading', { name: RENAMED })).toBeVisible()

	await page.getByRole('button', { name: 'New place' }).click()
	const form = page.getByRole('form', { name: 'New place' })
	await expect(page).toHaveURL(new RegExp(`/collection/${collectionId}/place/new`))
	await expect(form.getByText(RENAMED)).toBeVisible()
	await form.getByRole('textbox', { name: 'Name' }).fill(`Added from collection ${STAMP}`)
	await form.getByRole('button', { name: 'Create', exact: true }).click()

	await expect(page).toHaveURL(new RegExp(`/collection/${collectionId}/place/[^/]+$`))
	await expect(page.getByRole('complementary').getByRole('heading', { name: `Added from collection ${STAMP}` })).toBeVisible()
})
