/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { defineConfig, devices } from '@playwright/test'
import { homedir } from 'node:os'
import { join } from 'node:path'

/*
 * End-to-end tests against a development Nextcloud with Tripbook enabled, served by PHP's
 * built-in web server (like tests/Integration/Controller/OcsHttpTestCase.php does).
 *   NEXTCLOUD_ROOT  the Nextcloud install (default ~/nc35)
 *   E2E_PORT        the port to serve it on (default 8089)
 *   CHROMIUM_PATH   a system Chromium instead of Playwright's own (e.g. /usr/bin/chromium)
 */
const nextcloudRoot = process.env.NEXTCLOUD_ROOT ?? join(homedir(), 'nc35')
const port = Number(process.env.E2E_PORT ?? 8089)
// "localhost" is a trusted domain of a default install.
const baseURL = `http://localhost:${port}`

export default defineConfig({
	testDir: './tests/e2e',
	// One Nextcloud on SQLite: run the tests one after the other.
	workers: 1,
	// PHP's built-in server handles one request at a time: Nextcloud pages load slowly.
	timeout: 120_000,
	expect: { timeout: 30_000 },
	forbidOnly: !!process.env.CI,
	reporter: process.env.CI ? 'github' : 'list',
	use: {
		baseURL,
		trace: 'retain-on-failure',
		screenshot: 'only-on-failure',
	},
	webServer: {
		command: `php -S localhost:${port} -t ${nextcloudRoot}`,
		url: `${baseURL}/status.php`,
		reuseExistingServer: !process.env.CI,
	},
	projects: [
		{
			name: 'chromium',
			use: {
				...devices['Desktop Chrome'],
				launchOptions: { executablePath: process.env.CHROMIUM_PATH },
			},
		},
	],
})
