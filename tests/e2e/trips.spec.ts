/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { Buffer } from 'node:buffer'
import { readFileSync } from 'node:fs'
import { join } from 'node:path'
import { login, PASSWORD, tripbookApi, USER } from './support/nextcloud.ts'
import { stubMapStyle } from './support/places.ts'
import { NORTHERN_NAME, SOUTHERN_NAME, useStubbedTripServices } from './support/tripServices.ts'

// Unique, so a leftover of an aborted run cannot satisfy the assertions.
const RUN = Date.now()
const FOLDER = `Trip e2e ${RUN}`
const TRIP_NAME = `Iceland ${RUN}`
const PLANNED_TRIP_NAME = `Alps Plan ${RUN}`
const SHARED_TRIP_NAME = `Shared Iceland ${RUN}`
const STOP_NAME = `Where we landed ${RUN}`
const FIXTURES = join(import.meta.dirname, '..', 'fixtures', 'trip')
const PHOTOS = ['day1-geotagged.jpg', 'day2-geotagged.jpg', 'day2-no-position.jpg']

let api: APIRequestContext | undefined
let dav: APIRequestContext | undefined
let tripId: string | undefined
let plannedTripId: string | undefined
let sharedTripId: string | undefined
let folderId: number | undefined
let restoreServices: (() => Promise<void>) | undefined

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

/** Where the elements are across the page, left to right, to the pixel. */
function horizontalCenters(elements: Locator): Promise<number[]> {
	return elements.evaluateAll((found) => found
		.map((element) => element.getBoundingClientRect())
		.map((box) => Math.round(box.x + box.width / 2))
		.sort((a, b) => a - b))
}

/** Stubs window.print() and records how many times it ran and how many stops were visible during it. */
async function installPrintSpy(page: Page, stopSelector: string): Promise<void> {
	await page.evaluate((selector) => {
		const host = window as unknown as { __tripbookPrint?: { calls: number, stops: number } }
		host.__tripbookPrint = { calls: 0, stops: 0 }
		window.print = () => {
			host.__tripbookPrint!.calls += 1
			host.__tripbookPrint!.stops = document.querySelectorAll(selector).length
		}
	}, stopSelector)
}

function readPrintSpy(page: Page): Promise<{ calls: number, stops: number }> {
	return page.evaluate(() => (window as unknown as { __tripbookPrint: { calls: number, stops: number } }).__tripbookPrint)
}

test.beforeAll(async ({ baseURL }) => {
	restoreServices = await useStubbedTripServices()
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
	const [uploadedFolderId] = await fileIds(folder, '0')
	folderId = uploadedFolderId

	const created = await api.post('trips', { data: { name: TRIP_NAME } })
	tripId = (await created.json()).ocs.data.id
	const imported = await api.post(`trips/${tripId}/photos`, { data: { folderId } })
	expect((await imported.json()).ocs.data).toMatchObject({ added: 3, skipped: 0 })
})

test.afterAll(async () => {
	await api?.delete(`trips/${tripId}`)
	if (plannedTripId !== undefined) {
		await api?.delete(`trips/${plannedTripId}`)
	}
	if (sharedTripId !== undefined) {
		await api?.delete(`trips/${sharedTripId}`)
	}
	const found = await api?.get('places', { params: { search: STOP_NAME } })
	const places: Array<{ id: string }> = found?.ok() ? (await found.json()).ocs.data : []
	for (const place of places) {
		await api?.delete(`places/${place.id}`)
	}
	await dav?.delete(encodeURIComponent(FOLDER))
	await api?.dispose()
	await dav?.dispose()
	await restoreServices?.()
})

test('a trip from a folder shows its days, its stops, its map and its photos, and leaves the files when deleted', async ({ page }) => {
	await stubMapStyle(page)
	await login(page)
	await page.goto(`/index.php/apps/tripbook/trip/${tripId}`, { waitUntil: 'domcontentloaded' })

	await expect(page.getByRole('heading', { level: 2, name: TRIP_NAME })).toBeVisible()
	// The photo of 23:59 and the one of 00:01 fall on two days of the camera's local time.
	await expect(page.getByRole('heading', { level: 3 })).toHaveText(['Day 1 · Wed, Aug 12', 'Day 2 · Thu, Aug 13'])
	await expect(page.locator('canvas.maplibregl-canvas')).toBeVisible()
	await expect(page.getByText('1 photo without location')).toBeVisible()

	// One stop where each located photo was taken; the photo without position, taken hours later, is in none.
	await expect(page.locator('.trip-stop h4')).toHaveText([NORTHERN_NAME, SOUTHERN_NAME])
	await expect(page.getByRole('heading', { level: 4, name: 'Other photos' })).toBeVisible()
	await expect(page.locator('.trip-figures li')).toHaveText(['2 days', '187 km', '2 stops', '3 photos'])
	await expect(page.locator('.trip-map-stop')).toHaveText(['1', '2'])
	// Each number is over the thumbnail of the photo taken there.
	await expect.poll(() => horizontalCenters(page.locator('.trip-map-thumbnail'))).toEqual(await horizontalCenters(page.locator('.trip-map-stop')))

	const dayBar = page.getByRole('navigation', { name: 'Days of the trip' })
	await dayBar.getByRole('button', { name: 'Day 2' }).click()
	await expect(page.getByRole('heading', { level: 3 })).toHaveText(['Day 2 · Thu, Aug 13'])
	await expect(page.locator('.trip-map-stop')).toHaveText(['2'])
	await dayBar.getByRole('button', { name: 'All days' }).click()
	await expect(page.locator('.trip-map-stop')).toHaveText(['1', '2'])

	await page.getByRole('button', { name: 'Edit Name of the stop' }).first().click()
	await page.getByRole('textbox', { name: 'Name of the stop' }).fill(STOP_NAME)
	await page.getByRole('button', { name: 'Save' }).click()
	await expect(page.locator('.trip-stop h4')).toHaveText([STOP_NAME, SOUTHERN_NAME])

	await page.locator('.trip-days').getByRole('button', { name: 'Open photo' }).first().click()
	const lightbox = page.getByRole('dialog')
	await expect(lightbox.locator('.photo-lightbox__image')).toBeVisible()
	await expect(lightbox.locator('.photo-lightbox__thumb')).toHaveCount(3)
	await expect(lightbox.getByRole('button', { name: 'Previous photo' })).toBeDisabled()
	await page.keyboard.press('ArrowRight')
	await expect(lightbox.getByRole('button', { name: 'Previous photo' })).toBeEnabled()
	await lightbox.getByRole('button', { name: 'Set as cover' }).click()
	await expect(lightbox.getByRole('button', { name: 'Trip cover' })).toBeDisabled()
	await lightbox.getByRole('button', { name: 'Hide from trip' }).click()
	await expect(page.locator('.trip-figures li')).toContainText(['2 photos'])
	await page.keyboard.press('Escape')
	await expect(lightbox).toBeHidden()

	await page.getByRole('button', { name: 'Trip actions' }).click()
	await page.getByRole('menuitem', { name: 'Hidden photos (1)' }).click()
	await page.getByRole('button', { name: 'Show again' }).click()
	await expect(page.locator('.trip-figures li')).toContainText(['3 photos'])

	await page.getByRole('button', { name: 'Add trip notes' }).click()
	await page.getByRole('textbox', { name: 'Trip notes' }).fill('Ring road adventure')
	await page.getByRole('button', { name: 'Save', exact: true }).click()
	await expect(page.getByText('Ring road adventure')).toBeVisible()

	await page.getByRole('button', { name: 'Stop actions' }).first().click()
	await page.getByRole('menuitem', { name: 'Save as place' }).click()
	const form = page.getByRole('form', { name: 'New place' })
	await expect(form.getByRole('textbox', { name: 'Name' })).toHaveValue(STOP_NAME)
	await form.getByRole('button', { name: 'Create', exact: true }).click()
	await expect(page).toHaveURL(new RegExp(`/trip/${tripId}$`))
	const stopPlace = page.locator('a.stop-place')
	await expect(stopPlace).toHaveText(STOP_NAME)

	await stopPlace.click()
	const sidebar = page.getByRole('complementary')
	await expect(sidebar.getByRole('heading', { name: STOP_NAME })).toBeVisible()
	const visit = sidebar.getByRole('link', { name: new RegExp(`Visited on ${TRIP_NAME}`) })
	await expect(visit).toBeVisible()
	await sidebar.getByRole('tab', { name: 'Photos' }).click()
	const photo = sidebar.locator('.photo-tile__image')
	await expect(photo).toHaveCount(1)
	await expect.poll(() => photo.evaluate((image: HTMLImageElement) => image.naturalWidth)).toBeGreaterThan(0)
	await visit.click()
	await expect(page.getByRole('heading', { level: 2, name: TRIP_NAME })).toBeVisible()

	await page.getByRole('button', { name: 'Trip actions' }).click()
	await page.getByRole('menuitem', { name: 'Delete' }).click()
	await expect(page.getByText('Your photos stay in Files.')).toBeVisible()
	await page.getByRole('button', { name: 'Delete trip' }).click()
	await expect(page).toHaveURL(/\/apps\/tripbook\/$/)
	expect(await fileIds(encodeURIComponent(FOLDER), '1')).toHaveLength(PHOTOS.length + 1)
})

test('a planned trip scaffolds its days, adds located stops, reorders them and moves a stop across days', async ({ page }) => {
	const created = await client(api).post('trips', { data: { name: PLANNED_TRIP_NAME, startDate: '2026-09-01', endDate: '2026-09-02' } })
	expect(created.status()).toBe(201)
	plannedTripId = (await created.json()).ocs.data.id

	await stubMapStyle(page)
	await login(page)
	await page.goto(`/index.php/apps/tripbook/trip/${plannedTripId}`, { waitUntil: 'domcontentloaded' })

	await expect(page.getByRole('heading', { level: 2, name: PLANNED_TRIP_NAME })).toBeVisible()
	await expect(page.getByRole('heading', { level: 3 })).toHaveText(['Day 1 · Tue, Sep 1', 'Day 2 · Wed, Sep 2'])

	const addStopToDay1 = async (name: string, coords: string) => {
		await page.locator('.trip-days__day').first().getByRole('button', { name: 'Add stop' }).click()
		const dialog = page.getByRole('dialog', { name: 'Add stop' })
		await expect(dialog.locator('input[type="date"]')).toHaveValue('2026-09-01')
		await dialog.getByRole('textbox', { name: 'Name of the stop' }).fill(name)
		const coordInput = dialog.getByRole('textbox', { name: 'Coordinates (latitude, longitude)' })
		await coordInput.fill(coords)
		await coordInput.press('Enter')
		await dialog.getByRole('button', { name: 'Add stop' }).click()
		await expect(dialog).toBeHidden()
	}

	await addStopToDay1('Salzburg', '47.8095, 13.0550')
	await addStopToDay1('Innsbruck', '47.2692, 11.4041')

	await expect(page.locator('.trip-stop h4')).toHaveText(['Salzburg', 'Innsbruck'])
	await expect(page.locator('.trip-map-stop')).toHaveText(['1', '2'])

	await page.getByRole('button', { name: 'Stop actions' }).nth(1).click()
	await page.getByRole('menuitem', { name: 'Move earlier' }).click()
	await expect(page.locator('.trip-stop h4')).toHaveText(['Innsbruck', 'Salzburg'])

	await page.reload({ waitUntil: 'domcontentloaded' })
	await expect(page.locator('.trip-stop h4')).toHaveText(['Innsbruck', 'Salzburg'])

	await page.getByRole('button', { name: 'Stop actions' }).nth(1).click()
	await page.getByRole('menuitem', { name: 'Edit date and location' }).click()
	const editDialog = page.getByRole('dialog', { name: 'Edit stop' })
	await editDialog.locator('input[type="date"]').fill('2026-09-02')
	await editDialog.getByRole('button', { name: 'Save' }).click()
	await expect(editDialog).toBeHidden()

	await expect(page.locator('.trip-days__day').nth(0).locator('.trip-stop h4')).toHaveText(['Innsbruck'])
	await expect(page.locator('.trip-days__day').nth(1).locator('.trip-stop h4')).toHaveText(['Salzburg'])

	// Importing a GPX file appends its waypoints as ordered stops on the matching day.
	const gpxImported = page.waitForResponse((response) => response.url().endsWith(`/trips/${plannedTripId}/gpx`) && response.request().method() === 'POST')
	await page.locator('input.trip-view__file-input').setInputFiles({
		name: 'alps.gpx',
		mimeType: 'application/gpx+xml',
		buffer: Buffer.from('<?xml version="1.0" encoding="UTF-8"?><gpx version="1.1"><wpt lat="47.5622" lon="13.6493"><name>Hallstatt</name><time>2026-09-02T11:00:00Z</time></wpt></gpx>'),
	})
	expect((await gpxImported).status()).toBe(200)
	await expect(page.locator('.trip-days__day').nth(1).locator('.trip-stop h4')).toHaveText(['Salzburg', 'Hallstatt'])
})

test('a shared trip opens without login and respects visibility toggles and revocation', async ({ page, browser }) => {
	const created = await client(api).post('trips', { data: { name: SHARED_TRIP_NAME, notes: 'Public road diary' } })
	expect(created.status()).toBe(201)
	sharedTripId = (await created.json()).ocs.data.id
	await client(api).post(`trips/${sharedTripId}/photos`, { data: { folderId } })
	const details = (await (await client(api).get(`trips/${sharedTripId}`)).json()).ocs.data
	const hiddenPhoto = details.photos[2]
	await client(api).put(`trip-photos/${hiddenPhoto.id}`, {
		data: { hidden: true },
		headers: { 'If-Match': `"${hiddenPhoto.version}"` },
	})

	await stubMapStyle(page)
	await login(page)
	await page.goto(`/index.php/apps/tripbook/trip/${sharedTripId}`, { waitUntil: 'domcontentloaded' })
	await page.getByRole('button', { name: 'Share trip' }).click()
	const shareDialog = page.getByRole('dialog', { name: 'Share trip' })
	await shareDialog.getByRole('button', { name: 'Create public link' }).click()
	const urlInput = shareDialog.getByRole('textbox', { name: 'Public link' })
	await expect(urlInput).toBeVisible()
	const sharePath = new URL(await urlInput.inputValue()).pathname

	const anonContext = await browser.newContext()
	try {
		const anonPage = await anonContext.newPage()
		await stubMapStyle(anonPage)
		await anonPage.goto(sharePath, { waitUntil: 'domcontentloaded' })

		await expect(anonPage).toHaveTitle(new RegExp(SHARED_TRIP_NAME))
		await expect(anonPage.locator('main').getByRole('heading', { level: 1, name: SHARED_TRIP_NAME })).toBeVisible()
		await expect(anonPage.getByText('Public road diary')).toBeHidden()
		await expect(anonPage.getByText('Shared with Tripbook')).toBeVisible()
		await expect(anonPage.locator('.trip-photo-tile')).toHaveCount(2)
		const tileImage = anonPage.locator('.trip-photo-tile img').first()
		await tileImage.scrollIntoViewIfNeeded()
		await expect.poll(() => tileImage.evaluate((img: HTMLImageElement) => img.naturalWidth)).toBeGreaterThan(0)

		const publicGpxHref = await anonPage.getByRole('link', { name: 'Export GPX' }).getAttribute('href')
		expect(publicGpxHref).toBeTruthy()
		const publicGpx = await anonContext.request.get(publicGpxHref!)
		expect(publicGpx.status()).toBe(200)
		expect(await publicGpx.text()).toContain('<wpt')

		// Public Print unfolds collapsed days while printing and hides action buttons under print media.
		await anonPage.locator('.public-trip__day-toggle').first().click()
		await expect(anonPage.locator('.public-trip__day').first().locator('.public-trip__stop')).toHaveCount(0)
		await installPrintSpy(anonPage, '.public-trip__stop')
		await anonPage.getByRole('button', { name: 'Print', exact: true }).click()
		await expect.poll(async () => (await readPrintSpy(anonPage)).calls).toBe(1)
		const publicPrintState = await readPrintSpy(anonPage)
		expect(publicPrintState.stops).toBeGreaterThan(0)
		await anonPage.locator('.public-trip__day-toggle').first().click()

		await anonPage.emulateMedia({ media: 'print' })
		await expect(anonPage.locator('.public-trip__actions')).toBeHidden()
		await expect(anonPage.locator('main').getByRole('heading', { level: 1, name: SHARED_TRIP_NAME })).toBeVisible()
		await anonPage.emulateMedia({ media: 'screen' })

		// Trips dashboard widget lists the user's trips via Nextcloud's Dashboard v2 API.
		const dashboardResponse = await page.request.get('/ocs/v2.php/apps/dashboard/api/v2/widget-items?widgets[]=tripbook_trips', {
			headers: { 'OCS-APIRequest': 'true', Accept: 'application/json' },
		})
		expect(dashboardResponse.status()).toBe(200)
		const dashboardItems: Array<{ title: string, link: string, subtitle: string }> = (await dashboardResponse.json()).ocs.data.tripbook_trips.items
		expect(dashboardItems.some((item) => item.title === SHARED_TRIP_NAME && item.link.endsWith(`/trip/${sharedTripId}`))).toBe(true)

		// Owner GPX download works and the Trips overview gallery shows cover cards and filters.
		const ownerGpx = await page.request.get(`/ocs/v2.php/apps/tripbook/api/v1/trips/${sharedTripId}/gpx`)
		expect(ownerGpx.status()).toBe(200)
		expect(await ownerGpx.text()).toContain('<wpt')

		await page.goto('/index.php/apps/tripbook/trips', { waitUntil: 'domcontentloaded' })
		const sharedCard = page.locator('article.trip-card', { hasText: SHARED_TRIP_NAME })
		await expect(sharedCard).toBeVisible()
		await expect(sharedCard.getByText('Shared', { exact: true })).toBeVisible()
		const cardCover = sharedCard.locator('img.trip-card__cover')
		await cardCover.scrollIntoViewIfNeeded()
		await expect.poll(() => cardCover.evaluate((img: HTMLImageElement) => img.naturalWidth)).toBeGreaterThan(0)

		await page.getByRole('button', { name: /Shared/ }).click()
		await expect(sharedCard).toBeVisible()
		await expect(page.locator('article.trip-card', { hasText: PLANNED_TRIP_NAME })).toHaveCount(0)

		const modeGroup = page.getByRole('group', { name: 'View mode' })
		await modeGroup.getByRole('button', { name: 'Map' }).click()
		await expect(page.locator('.trips-overview-map canvas.maplibregl-canvas')).toBeVisible()
		await expect(page.getByText(/\d+ trips? on map/)).toBeVisible()
		await modeGroup.getByRole('button', { name: 'Grid' }).click()

		await sharedCard.getByRole('link', { name: SHARED_TRIP_NAME }).click()
		await expect(page).toHaveURL(new RegExp(`/trip/${sharedTripId}$`))

		// Owner Print action unfolds collapsed days while printing and hides chrome in print media.
		await page.locator('.trip-days__toggle').first().click()
		await expect(page.locator('.trip-days__day').first().locator('.trip-stop')).toHaveCount(0)
		await installPrintSpy(page, '.trip-stop')
		await page.getByRole('button', { name: 'Trip actions' }).click()
		await page.getByRole('menuitem', { name: 'Print', exact: true }).click()
		await expect.poll(async () => (await readPrintSpy(page)).calls).toBe(1)
		const ownerPrintState = await readPrintSpy(page)
		expect(ownerPrintState.stops).toBeGreaterThan(0)
		await page.locator('.trip-days__toggle').first().click()

		await page.emulateMedia({ media: 'print' })
		await expect(page.locator('.trip-header__actions')).toBeHidden()
		await expect(page.locator('#header')).toBeHidden()
		await expect(page.getByRole('heading', { level: 2, name: SHARED_TRIP_NAME })).toBeVisible()
		await page.emulateMedia({ media: 'screen' })

		await page.getByRole('button', { name: 'Share trip' }).click()
		await expect(shareDialog).toBeVisible()

		const notesSaved = page.waitForResponse((response) => response.url().endsWith(`/trips/${sharedTripId}/share`) && response.request().method() === 'PUT')
		await shareDialog.getByText('Show notes').click()
		expect((await notesSaved).status()).toBe(200)
		await anonPage.reload({ waitUntil: 'domcontentloaded' })
		await expect(anonPage.locator('main').getByRole('heading', { level: 1, name: SHARED_TRIP_NAME })).toBeVisible()
		await expect(anonPage.getByText('Public road diary')).toBeVisible()

		await shareDialog.getByRole('button', { name: 'Stop sharing' }).click()
		await expect(shareDialog.getByText('Revoke this public link?')).toBeVisible()
		await shareDialog.getByRole('button', { name: 'Stop sharing' }).click()
		await expect(shareDialog.getByRole('button', { name: 'Create public link' })).toBeVisible()
		const revoked = await anonContext.request.get(sharePath)
		expect(revoked.status()).toBe(404)
	} finally {
		await anonContext.close()
	}
})
