/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { request } from '@playwright/test'
import { execFile } from 'node:child_process'
import { homedir } from 'node:os'
import { join } from 'node:path'
import { promisify } from 'node:util'

/** The Nextcloud the tests run against (see playwright.config.ts). */
export const NEXTCLOUD_ROOT = process.env.NEXTCLOUD_ROOT ?? join(homedir(), 'nc35')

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

const execFileAsync = promisify(execFile)

/** Runs an `occ` command of the Nextcloud under test and returns its output; asynchronous, so that stubs of this process can answer the command's requests. */
export async function occ(...args: string[]): Promise<string> {
	const { stdout } = await execFileAsync('php', [join(NEXTCLOUD_ROOT, 'occ'), ...args])
	return stdout
}
