/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { login, tripbookApi } from './support/nextcloud.ts'
import { stubMapStyle } from './support/places.ts'
import { solidPng } from './support/png.ts'
import { computeDriveTimes, useStubbedRouting } from './support/routing.ts'

// Unique, so a leftover of an aborted run cannot satisfy the assertions and the search isolates the test places.
const STAMP = Date.now()
const NEAR = `Near fountain ${STAMP}`
const FAR = `Far lighthouse ${STAMP}`
const CREATED = `Autofilled bridge ${STAMP}`
const COLLECTION = `Weekend ${STAMP}`

/* One degree of latitude is one hour of driving in the routing stub: from home, NEAR is 30 minutes away, FAR three and a half hours. */
const HOME = { lat: 40, lon: -3, label: 'Test home' }
const NEAR_LATITUDE = 40.5
const FAR_LATITUDE = 43.5
const LONGITUDE = -3

const AUTOFILL = {
	status: 'done',
	draft: {
		name: CREATED,
		latitude: 41.1,
		longitude: -3.2,
		locationText: 'Somewhere, Spain',
		category: 'general',
		description: 'A stone bridge over a river.',
		tags: [],
		link: null,
		photoSuggestions: [],
		fieldSources: { name: 'osm', locationText: 'osm', description: 'wikipedia' },
	},
	sources: [{ kind: 'osm', url: 'https://osm.example/node/1' }],
}

/** The envelope the OCS API wraps its answers in. */
function ocs(data: unknown) {
	return { ocs: { meta: { status: 'ok', statuscode: 200 }, data } }
}

let api: APIRequestContext | undefined
let restoreRouting: (() => Promise<void>) | undefined
let collectionId: string | undefined

function client(): APIRequestContext {
	if (api === undefined) {
		throw new Error('The API client is created in beforeAll')
	}
	return api
}

async function createPlace(name: string, latitude: number): Promise<string> {
	const created = await client().post('places', { data: { name, latitude, longitude: LONGITUDE } })
	expect(created.status()).toBe(201)
	return (await created.json()).ocs.data.id
}

test.beforeAll(async ({ baseURL }) => {
	api = await tripbookApi(baseURL ?? '')
	restoreRouting = await useStubbedRouting(client(), HOME)
	const placeIds = [await createPlace(NEAR, NEAR_LATITUDE), await createPlace(FAR, FAR_LATITUDE)]
	await computeDriveTimes(placeIds)
	const collection = await client().post('collections', { data: { name: COLLECTION } })
	expect(collection.status()).toBe(201)
	collectionId = (await collection.json()).ocs.data.id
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
	await restoreRouting?.()
	await api?.dispose()
})

test('a user browses, filters, rates, maps, creates, uploads and collects', async ({ page }) => {
	await stubMapStyle(page)
	await page.route(/\/api\/v1\/autofill$/, (route) => route.fulfill({ status: 202, json: ocs({ id: 'job-1' }) }))
	await page.route(/\/api\/v1\/autofill\/job-1$/, (route) => route.fulfill({ json: ocs(AUTOFILL) }))
	await login(page)
	const sidebar = page.getByRole('complementary')

	await test.step('browse the places', async () => {
		await page.goto(`/index.php/apps/tripbook/?search=${encodeURIComponent(STAMP.toString())}`, { waitUntil: 'domcontentloaded' })

		await expect(page.getByRole('link', { name: new RegExp(NEAR) })).toBeVisible()
		await expect(page.getByRole('link', { name: new RegExp(FAR) })).toBeVisible()
	})

	await test.step('filter by drive time', async () => {
		await page.getByRole('button', { name: 'Filters' }).click()
		// The first list opens over the popover's own fields: it must be on top, not under the popover.
		const category = page.getByRole('combobox', { name: 'Category' })
		await category.click()
		await page.getByRole('option').first().click({ trial: true })
		await category.click()
		await page.getByRole('combobox', { name: 'Max drive time' }).click()
		await page.getByRole('option', { name: 'Up to 2 h' }).click()
		await page.keyboard.press('Escape')
		await expect(page.getByRole('combobox', { name: 'Max drive time' })).toBeHidden()

		await expect(page.getByRole('link', { name: new RegExp(FAR) })).toBeHidden()
		await expect(page.getByRole('link', { name: new RegExp(NEAR) })).toBeVisible()
	})

	await test.step('open the sidebar and rate the place', async () => {
		await page.getByRole('link', { name: new RegExp(NEAR) }).click()
		await expect(sidebar.getByRole('heading', { name: NEAR })).toBeVisible()

		await sidebar.getByRole('button', { name: '4 stars' }).click()

		await expect(sidebar.getByRole('button', { name: '4 stars' })).toHaveAttribute('aria-pressed', 'true')
		await sidebar.getByRole('button', { name: 'Close sidebar' }).click()
		await expect(page.getByRole('article').filter({ has: page.getByRole('link', { name: new RegExp(NEAR) }) }).getByRole('img', { name: '4 stars' })).toBeVisible()
	})

	await test.step('see the place on the map', async () => {
		await page.getByRole('navigation', { name: 'Places' }).getByRole('link', { name: 'Map' }).click()

		await expect(page.locator('canvas.maplibregl-canvas')).toBeVisible()
		await expect(page).toHaveURL(/\/map\?/)
	})

	await test.step('go back to the grid', async () => {
		await page.getByRole('navigation', { name: 'Places' }).getByRole('link', { name: 'All places' }).click()

		await expect(page.getByRole('link', { name: new RegExp(NEAR) })).toBeVisible()
	})

	await test.step('create a place from the autofill', async () => {
		await page.getByRole('button', { name: 'New place' }).click()
		const form = page.getByRole('form', { name: 'New place' })
		await form.getByRole('textbox', { name: 'Fill in from the web' }).fill('Autofilled bridge')
		await form.getByRole('button', { name: 'Fill in', exact: true }).click()
		await expect(form.getByRole('textbox', { name: 'Name' })).toHaveValue(CREATED)
		await form.getByRole('button', { name: 'Create', exact: true }).click()

		await expect(page).toHaveURL(/\/place\/(?!new)[^/?]+/)
		await expect(sidebar.getByRole('heading', { name: CREATED })).toBeVisible()
	})

	await test.step('upload a photo', async () => {
		await sidebar.getByRole('tab', { name: 'Photos' }).click()

		await sidebar.locator('input[type="file"]').setInputFiles({ name: 'bridge.png', mimeType: 'image/png', buffer: solidPng(64, [200, 120, 40]) })

		const tile = sidebar.locator('.photo-tile__image')
		await expect(tile).toHaveCount(1)
		// A browser fetches the preview without the OCS header: the image must actually be drawn.
		await expect.poll(() => tile.evaluate((image: HTMLImageElement) => image.naturalWidth)).toBeGreaterThan(0)
	})

	await test.step('add the place to a collection', async () => {
		await page.goto(`/index.php/apps/tripbook/?search=${encodeURIComponent(CREATED)}`, { waitUntil: 'domcontentloaded' })

		await page.getByRole('button', { name: `Actions for ${CREATED}` }).click()
		await page.getByRole('menuitemcheckbox', { name: COLLECTION }).check()

		await expect(page.getByRole('menuitemcheckbox', { name: COLLECTION })).toBeChecked()
	})
})
