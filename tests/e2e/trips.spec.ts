/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { readFileSync } from 'node:fs'
import { join } from 'node:path'
import { login, PASSWORD, tripbookApi, USER } from './support/nextcloud.ts'
import { stubMapStyle } from './support/places.ts'

// Unique, so a leftover of an aborted run cannot satisfy the assertions.
const RUN = Date.now()
const FOLDER = `Trip e2e ${RUN}`
const TRIP_NAME = `Iceland ${RUN}`
const FIXTURES = join(import.meta.dirname, '..', 'fixtures', 'trip')
const PHOTOS = ['day1-geotagged.jpg', 'day2-geotagged.jpg', 'day2-no-position.jpg']

let api: APIRequestContext | undefined
let dav: APIRequestContext | undefined
let tripId: string | undefined

function client<T>(value: T | undefined): T {
	if (value === undefined) {
		throw new Error('The clients are created in beforeAll')
	}
	return value
}

/** The ids of the folder's children (or of the folder itself with depth 0). */
async function fileIds(path: string, depth: '0' | '1'): Promise<number[]> {
	const response = await client(dav).fetch(path, {
		method: 'PROPFIND',
		headers: { Depth: depth, 'Content-Type': 'application/xml' },
		data: '<?xml version="1.0"?><d:propfind xmlns:d="DAV:" xmlns:oc="http://owncloud.org/ns"><d:prop><oc:fileid/></d:prop></d:propfind>',
	})
	expect(response.status()).toBe(207)
	return [...(await response.text()).matchAll(/<oc:fileid>(\d+)<\/oc:fileid>/g)].map((match) => Number(match[1]))
}

test.beforeAll(async ({ baseURL }) => {
	api = await tripbookApi(baseURL ?? '')
	dav = await request.newContext({
		baseURL: `${baseURL}/remote.php/dav/files/${encodeURIComponent(USER)}/`,
		httpCredentials: { username: USER, password: PASSWORD, send: 'always' },
	})
	const folder = encodeURIComponent(FOLDER)
	expect((await dav.fetch(folder, { method: 'MKCOL' })).status()).toBe(201)
	for (const photo of PHOTOS) {
		const response = await dav.put(`${folder}/${photo}`, { data: readFileSync(join(FIXTURES, photo)) })
		expect(response.ok()).toBe(true)
	}
	const [folderId] = await fileIds(folder, '0')

	const created = await api.post('trips', { data: { name: TRIP_NAME } })
	tripId = (await created.json()).ocs.data.id
	const imported = await api.post(`trips/${tripId}/photos`, { data: { folderId } })
	expect((await imported.json()).ocs.data).toMatchObject({ added: 3, skipped: 0 })
})

test.afterAll(async () => {
	await api?.delete(`trips/${tripId}`)
	await dav?.delete(encodeURIComponent(FOLDER))
	await api?.dispose()
	await dav?.dispose()
})

test('a trip from a folder shows its days, its map and its photos, and leaves the files when deleted', async ({ page }) => {
	await stubMapStyle(page)
	await login(page)
	await page.goto(`/index.php/apps/tripbook/trip/${tripId}`, { waitUntil: 'domcontentloaded' })

	await expect(page.getByRole('heading', { level: 2, name: TRIP_NAME })).toBeVisible()
	// The photo of 23:59 and the one of 00:01 fall on two days of the camera's local time.
	await expect(page.getByRole('heading', { level: 3 })).toHaveText(['Day 1 · Wed, Aug 12', 'Day 2 · Thu, Aug 13'])
	await expect(page.locator('canvas.maplibregl-canvas')).toBeVisible()
	await expect(page.getByText('1 photo without location')).toBeVisible()

	await page.getByRole('button', { name: 'Open photo' }).first().click()
	const lightbox = page.getByRole('dialog')
	await expect(lightbox.locator('img')).toBeVisible()
	await expect(lightbox.getByRole('button', { name: 'Previous photo' })).toBeDisabled()
	await page.keyboard.press('ArrowRight')
	await expect(lightbox.getByRole('button', { name: 'Previous photo' })).toBeEnabled()
	await page.keyboard.press('Escape')
	await expect(lightbox).toBeHidden()

	await page.getByRole('button', { name: 'Delete' }).click()
	await expect(page.getByText('Your photos stay in Files.')).toBeVisible()
	await page.getByRole('button', { name: 'Delete trip' }).click()
	await expect(page).toHaveURL(/\/apps\/tripbook\/$/)
	expect(await fileIds(encodeURIComponent(FOLDER), '1')).toHaveLength(PHOTOS.length + 1)
})
