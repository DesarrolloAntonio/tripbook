/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { login, openApp, PASSWORD, tripbookApi, USER } from './support/nextcloud.ts'
import { solidPng } from './support/png.ts'

const PLACE_NAME = `Reference test place ${Date.now()}`
const WIDGET_TYPE = 'tripbook_place'
const SCREENSHOT = process.env.REFERENCE_SCREENSHOT
const COVER_SCREENSHOT = process.env.REFERENCE_COVER_SCREENSHOT

let api: APIRequestContext | undefined
let placeId = ''

test.beforeAll(async ({ baseURL }) => {
	api = await tripbookApi(baseURL ?? '')
	const created = await api.post('places', { data: { name: PLACE_NAME, category: 'hotel', locationText: 'Segovia', rating: 4 } })
	expect(created.status()).toBe(201)
	placeId = (await created.json()).ocs.data.id
})

test.afterAll(async () => {
	await api?.delete(`places/${placeId}`)
	await api?.dispose()
})

test('a pasted place link resolves to a rich object and the widget draws it', async ({ page, playwright, baseURL }) => {
	const link = `${baseURL}/index.php/apps/tripbook/place/${placeId}`
	const references = await playwright.request.newContext({
		baseURL,
		httpCredentials: { username: USER, password: PASSWORD, send: 'always' },
		extraHTTPHeaders: { 'OCS-APIRequest': 'true', Accept: 'application/json' },
	})
	const resolved = await references.get('/ocs/v2.php/references/resolve', { params: { reference: link } })
	expect(resolved.status()).toBe(200)
	const reference = (await resolved.json()).ocs.data.references[link]
	expect(reference.richObjectType).toBe(WIDGET_TYPE)
	expect(reference.richObject).toMatchObject({ id: placeId, name: PLACE_NAME, locationText: 'Segovia', category: 'hotel', rating: 4 })

	// Text and Talk load the script on RenderReferenceEvent; here the page loads it directly.
	await login(page)
	await openApp(page)
	await page.addScriptTag({ url: '/apps/tripbook/js/tripbook-reference.mjs', type: 'module' })
	await page.addStyleTag({ url: '/apps/tripbook/css/tripbook-reference.css' })
	await page.waitForFunction((type) => Boolean((window as unknown as { _vue_richtext_widgets?: Record<string, unknown> })._vue_richtext_widgets?.[type]), WIDGET_TYPE)
	await page.evaluate(({ type, richObject }) => {
		const host = document.createElement('div')
		host.id = 'reference-host'
		host.style.cssText = 'max-width: 420px; margin: 24px;'
		document.body.prepend(host)
		const widgets = (window as unknown as { _vue_richtext_widgets: Record<string, { callback: (el: HTMLElement, props: unknown) => void }> })._vue_richtext_widgets
		widgets[type]!.callback(host, { richObjectType: type, richObject, accessible: true, interactive: false })
	}, { type: WIDGET_TYPE, richObject: reference.richObject })

	const card = page.locator('#reference-host a.place-reference')
	await expect(card).toContainText(PLACE_NAME)
	await expect(card).toContainText('Segovia')
	await expect(card).toHaveAttribute('href', reference.richObject.url)
	if (SCREENSHOT) {
		await card.screenshot({ path: SCREENSHOT })
	}
	await references.dispose()
})

test('the card shows a real cover next to the drive time', async ({ page, playwright, baseURL }, testInfo) => {
	const photo = await api?.post(`places/${placeId}/photos`, { data: {} })
	expect(photo?.status()).toBe(201)
	const photoId = (await photo!.json()).ocs.data.id
	const upload = await api?.put(`photos/${photoId}/content`, { data: solidPng(400, [200, 120, 40]), headers: { 'Content-Type': 'image/png' } })
	expect(upload?.status()).toBe(200)
	const etag = (await api?.get(`places/${placeId}`))?.headers().etag ?? ''
	const cover = await api?.put(`places/${placeId}`, { data: { name: PLACE_NAME, coverPhotoId: photoId }, headers: { 'If-Match': etag } })
	expect(cover?.status()).toBe(200)
	const references = await playwright.request.newContext({
		baseURL,
		httpCredentials: { username: USER, password: PASSWORD, send: 'always' },
		extraHTTPHeaders: { 'OCS-APIRequest': 'true', Accept: 'application/json' },
	})
	const link = `${baseURL}/index.php/apps/tripbook/place/${placeId}`
	const resolved = await references.get('/ocs/v2.php/references/resolve', { params: { reference: link } })
	const { richObject } = (await resolved.json()).ocs.data.references[link]
	expect(richObject.coverUrl).toContain(`/photos/${photoId}/preview`)

	await login(page)
	await openApp(page)
	await page.addScriptTag({ url: '/apps/tripbook/js/tripbook-reference.mjs', type: 'module' })
	await page.addStyleTag({ url: '/apps/tripbook/css/tripbook-reference.css' })
	await page.waitForFunction((type) => Boolean((window as unknown as { _vue_richtext_widgets?: Record<string, unknown> })._vue_richtext_widgets?.[type]), WIDGET_TYPE)
	// The drive time needs a routing service; the card gets the text the server words it with.
	await page.evaluate(({ type, richObject: rich }) => {
		const host = document.createElement('div')
		host.id = 'reference-host'
		host.style.cssText = 'max-width: 420px; margin: 24px; background: var(--color-main-background);'
		document.body.prepend(host)
		const widgets = (window as unknown as { _vue_richtext_widgets: Record<string, { callback: (el: HTMLElement, props: unknown) => void }> })._vue_richtext_widgets
		widgets[type]!.callback(host, { richObjectType: type, richObject: { ...rich, driveTime: '1 h 20 min' }, accessible: true, interactive: false })
	}, { type: WIDGET_TYPE, richObject })

	const card = page.locator('#reference-host a.place-reference')
	await expect(card).toContainText('1 h 20 min')
	await expect.poll(() => card.locator('img').evaluate((image: HTMLImageElement) => image.naturalWidth)).toBeGreaterThan(0)
	await card.screenshot({ path: COVER_SCREENSHOT ?? testInfo.outputPath('cover.png') })
	await references.dispose()
})

test('a deleted place resolves to no rich object', async ({ playwright, baseURL }) => {
	const created = await api?.post('places', { data: { name: 'To be deleted' } })
	expect(created?.status()).toBe(201)
	const deletedId = (await created!.json()).ocs.data.id
	await api?.delete(`places/${deletedId}`)
	const references = await playwright.request.newContext({
		baseURL,
		httpCredentials: { username: USER, password: PASSWORD, send: 'always' },
		extraHTTPHeaders: { 'OCS-APIRequest': 'true', Accept: 'application/json' },
	})

	const link = `${baseURL}/index.php/apps/tripbook/place/${deletedId}`
	const resolved = await references.get('/ocs/v2.php/references/resolve', { params: { reference: link } })

	expect(resolved.status()).toBe(200)
	// Nothing of the place: no preview at all (the link is not an external page that could be fetched).
	expect((await resolved.json()).ocs.data.references[link]?.richObjectType).not.toBe(WIDGET_TYPE)
	await references.dispose()
})
