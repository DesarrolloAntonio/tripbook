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
const PLACE = `Categorized place ${STAMP}`
const CATEGORY = `Category ${STAMP}`

let api: APIRequestContext | undefined
let placeId: string | undefined

test.beforeAll(async ({ baseURL }) => {
	api = await tripbookApi(baseURL ?? '')
	placeId = await seedPlace(api, PLACE, 40.4168, -3.7038)
})

test.afterAll(async () => {
	if (placeId !== undefined) {
		await api?.delete(`places/${placeId}`)
	}
	const listed = await api?.get('categories')
	const categories: Array<{ id: string, name: string }> = listed?.ok() ? (await listed.json()).ocs.data : []
	for (const category of categories.filter(({ name }) => name === CATEGORY)) {
		await api?.delete(`categories/${category.id}`)
	}
	await api?.dispose()
})

/** Puts the test place in the category named CATEGORY, as another client would. */
async function assignCategory(): Promise<void> {
	const categories: Array<{ id: string, name: string }> = (await (await api!.get('categories')).json()).ocs.data
	const category = categories.find(({ name }) => name === CATEGORY)
	const place = (await (await api!.get(`places/${placeId}`)).json()).ocs.data
	const updated = await api!.put(`places/${placeId}`, { data: { category: category?.id }, headers: { 'If-Match': `"${place.version}"` } })
	expect(updated.status()).toBe(200)
}

test('a category is created in the navigation, filters its places and, once deleted, leaves them in General', async ({ page }) => {
	await login(page)
	await page.goto(`/index.php/apps/tripbook/?search=${encodeURIComponent(PLACE)}`, { waitUntil: 'domcontentloaded' })
	const navigation = page.getByRole('navigation', { name: 'Places' })
	const card = page.locator('.place-card').filter({ has: page.getByRole('link', { name: PLACE }) })

	await test.step('create the category', async () => {
		await navigation.getByText('New category').click()
		const dialog = page.getByRole('dialog', { name: 'New category' })
		await dialog.getByRole('textbox', { name: 'Name' }).fill(CATEGORY)
		await dialog.getByRole('button', { name: 'Create' }).click()
		await expect(navigation.getByRole('link', { name: CATEGORY })).toBeVisible()
	})

	await test.step('see it on the card of a place in it', async () => {
		await assignCategory()
		await page.goto(`/index.php/apps/tripbook/?search=${encodeURIComponent(PLACE)}`, { waitUntil: 'domcontentloaded' })
		await expect(card).toContainText(CATEGORY)
	})

	await test.step('filter by it', async () => {
		await navigation.getByRole('link', { name: CATEGORY }).click()
		await expect(page).toHaveURL(/[?&]category=[0-9a-f-]{36}/)
		await expect(card).toBeVisible()
	})

	await test.step('delete it: the place shows General', async () => {
		const item = navigation.getByRole('listitem').filter({ has: page.getByRole('link', { name: CATEGORY }) })
		await item.hover()
		await item.getByRole('button', { name: 'Actions' }).click()
		await page.getByRole('menuitem', { name: 'Delete' }).click()
		await page.getByRole('dialog').getByRole('button', { name: 'Delete category' }).click()

		await expect(navigation.getByRole('link', { name: CATEGORY })).toBeHidden()
		await expect(page).not.toHaveURL(/category=/)
		await expect(card).toContainText('General')
	})
})
