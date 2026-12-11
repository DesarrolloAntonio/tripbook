/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import vue from '@vitejs/plugin-vue'
import { defineConfig } from 'vitest/config'

export default defineConfig({
	plugins: [vue()],
	// Set by @nextcloud/vite-config in the build; @nextcloud/vue reads them.
	define: {
		appName: JSON.stringify('tripbook'),
		appVersion: JSON.stringify('test'),
	},
	test: {
		include: ['tests/js/**/*.spec.ts'],
		environment: 'jsdom',
		setupFiles: ['tests/js/setup.ts'],
		// @nextcloud libraries import their CSS; let Vite process it.
		server: { deps: { inline: [/@nextcloud\//] } },
		coverage: {
			provider: 'v8',
			include: ['src/**/*.{ts,vue}'],
			reporter: ['text-summary', 'json-summary', 'html'],
			reportsDirectory: 'build/coverage/js',
			thresholds: {
				statements: 80,
				branches: 74,
				functions: 80,
				lines: 80,
			},
		},
	},
})
