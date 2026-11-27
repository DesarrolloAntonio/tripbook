/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { login, openApp, tripbookApi } from './support/nextcloud.ts'
import { solidPng } from './support/png.ts'

// Unique, so a leftover of an aborted run cannot satisfy the assertions.
const NAME = `Autofilled tower ${Date.now()}`

const EMPTY_STYLE = { version: 8, sources: {}, layers: [] }

const THUMB_URL = 'https://upload.example/thumb.png'

const DESCRIPTION = 'An iron lattice tower on the Champ de Mars.'

const SUGGESTION = {
	thumbUrl: THUMB_URL,
	fullUrl: 'https://upload.example/full.jpg',
	pageUrl: 'https://commons.example/File:Tower.jpg',
	author: 'A. Photographer',
	license: 'CC BY-SA 4.0',
	licenseUrl: 'https://licenses.example/by-sa/4.0',
}

const AUTOFILL = {
	status: 'done',
	draft: {
		name: NAME,
		latitude: 48.8584,
		longitude: 2.2945,
		locationText: 'Paris, France',
		category: 'general',
		description: DESCRIPTION,
		tags: [],
		link: null,
		photoSuggestions: [SUGGESTION],
		fieldSources: { name: 'osm', locationText: 'osm', description: 'wikipedia' },
	},
	sources: [
		{ kind: 'osm', url: 'https://osm.example/node/1' },
		{ kind: 'wikipedia', url: 'https://wiki.example/Tower' },
	],
}

/** The envelope the OCS API wraps its answers in. */
function ocs(data: unknown) {
	return { ocs: { meta: { status: 'ok', statuscode: 200 }, data } }
}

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

test('the form is filled from the web and the chosen photo is imported after saving', async ({ page }) => {
	const imports: unknown[] = []
	await page.route(/\/styles\//, (route) => route.fulfill({ json: EMPTY_STYLE }))
	await page.route(THUMB_URL, (route) => route.fulfill({ body: solidPng(8, [30, 120, 200]), contentType: 'image/png' }))
	await page.route(/\/api\/v1\/autofill$/, (route) => route.fulfill({ status: 202, json: ocs({ id: 'job-1' }) }))
	await page.route(/\/api\/v1\/autofill\/job-1$/, (route) => route.fulfill({ json: ocs(AUTOFILL) }))
	await page.route(/\/api\/v1\/places\/[^/]+\/photos\/import$/, (route) => {
		imports.push(route.request().postDataJSON())
		return route.fulfill({ status: 201, json: ocs({}) })
	})
	await login(page)
	await openApp(page)

	await page.getByRole('button', { name: 'New place' }).click()
	const form = page.getByRole('form', { name: 'New place' })
	await form.getByRole('textbox', { name: 'Fill in from the web' }).fill('Autofilled tower')
	await form.getByRole('button', { name: 'Fill in', exact: true }).click()

	await expect(form.getByRole('textbox', { name: 'Name' })).toHaveValue(NAME)
	await expect(form.getByRole('textbox', { name: 'Address or area' })).toHaveValue('Paris, France')
	await expect(form.getByRole('list', { name: 'Filled in from the web' })).toContainText('Description Wikipedia')
	await expect(form.getByRole('list', { name: 'Sources' }).getByRole('link', { name: 'OSM' })).toHaveAttribute('href', 'https://osm.example/node/1')
	await form.getByText('Add photo 1').click()
	await form.getByRole('button', { name: 'Create', exact: true }).click()

	await expect(page).toHaveURL(/\/place\/[^/]+$/)
	await expect.poll(() => imports).toEqual([{
		fullUrl: SUGGESTION.fullUrl,
		pageUrl: SUGGESTION.pageUrl,
		author: SUGGESTION.author,
		license: SUGGESTION.license,
	}])
})
