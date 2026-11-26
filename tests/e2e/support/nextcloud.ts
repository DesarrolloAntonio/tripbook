/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { request } from '@playwright/test'

export const USER = process.env.NC_USER ?? 'admin'

export const PASSWORD = process.env.NC_PASS ?? 'admin'

// PHP's built-in server has no rewrite rules: pages need index.php in the URL.
const APP_PATH = '/index.php/apps/tripbook/'

export async function login(page: Page): Promise<void> {
	await page.goto('/index.php/login', { waitUntil: 'domcontentloaded' })
	await page.locator('#user').fill(USER)
	await page.locator('#password').fill(PASSWORD)
	await page.locator('#password').press('Enter')
	await page.waitForURL('**/apps/**', { waitUntil: 'domcontentloaded' })
}

/** Opens Tripbook; its own requests are awaited by the assertions, not by the page load. */
export async function openApp(page: Page): Promise<void> {
	await page.goto(APP_PATH, { waitUntil: 'domcontentloaded' })
}

/** A client of the Tripbook OCS API, authenticated as the test user. */
export function tripbookApi(baseURL: string): Promise<APIRequestContext> {
	return request.newContext({
		baseURL: `${baseURL}/ocs/v2.php/apps/tripbook/api/v1/`,
		// 'always': Nextcloud answers 401 without a Basic challenge, so Playwright would never send them.
		httpCredentials: { username: USER, password: PASSWORD, send: 'always' },
		extraHTTPHeaders: { 'OCS-APIRequest': 'true', Accept: 'application/json' },
	})
}
