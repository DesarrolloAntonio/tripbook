/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect } from '@playwright/test'

/** A style without tiles: the tests need the map's own layers, not a tile server. */
const EMPTY_STYLE = { version: 8, sources: {}, layers: [] }

/** Answers the map's style request locally, so that no test depends on a tile server. */
export async function stubMapStyle(page: Page): Promise<void> {
	await page.route(/\/styles\//, (route) => route.fulfill({ json: EMPTY_STYLE }))
}

/** Creates a place through the API and returns its id. */
export async function seedPlace(api: APIRequestContext, name: string, latitude: number, longitude: number): Promise<string> {
	const created = await api.post('places', { data: { name, latitude, longitude } })
	expect(created.status()).toBe(201)
	return (await created.json()).ocs.data.id
}

/** Opens the map with the given search. */
export async function openMap(page: Page, search: string, position = ''): Promise<void> {
	await stubMapStyle(page)
	await page.goto(`/index.php/apps/tripbook/map?search=${encodeURIComponent(search)}${position}`, { waitUntil: 'domcontentloaded' })
}
