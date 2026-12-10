/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/*
 * Composes docs/screenshots/hero.png (1600 x 900) as a clean 3-panel Bento showcase
 * from the real captures (grid.png, trip.png, trip-photos.png) so the Nextcloud App Store
 * and README lead with a rich visual overview of places, trip routes, and the dark photo timeline.
 *
 *   CHROMIUM_PATH=/usr/bin/chromium node scripts/compose-hero.ts
 */

import type { Browser } from '@playwright/test'

import { chromium } from '@playwright/test'
import { readFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import process from 'node:process'
import { fileURLToPath } from 'node:url'

const SCREENSHOTS_DIR = join(dirname(fileURLToPath(import.meta.url)), '..', 'docs', 'screenshots')
const HERO_VIEWPORT = { width: 1600, height: 900 }

function dataUri(filename: string): string {
	const bytes = readFileSync(join(SCREENSHOTS_DIR, filename))
	return `data:image/png;base64,${bytes.toString('base64')}`
}

function buildHeroHtml(): string {
	const grid = dataUri('grid.png')
	const trip = dataUri('trip.png')
	const darkTimeline = dataUri('trip-photos.png')

	return `<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8" />
<style>
	* { box-sizing: border-box; margin: 0; padding: 0; }
	html, body {
		width: 1600px;
		height: 900px;
		overflow: hidden;
		background: #071320;
	}
	.canvas {
		position: relative;
		width: 1600px;
		height: 900px;
		overflow: hidden;
		padding: 28px;
		display: grid;
		grid-template-columns: 838px 1fr;
		grid-template-rows: 356px 1fr;
		gap: 22px;
		background:
			radial-gradient(ellipse 900px 620px at 14% 88%, rgba(245, 166, 35, 0.18), transparent 62%),
			radial-gradient(ellipse 880px 640px at 88% 12%, rgba(0, 146, 224, 0.36), transparent 58%),
			radial-gradient(ellipse 720px 540px at 66% 80%, rgba(16, 185, 129, 0.14), transparent 60%),
			linear-gradient(135deg, #07121f 0%, #0d2238 48%, #0e3552 100%);
	}
	.canvas::before {
		content: '';
		position: absolute;
		inset: 0;
		pointer-events: none;
		background-image: radial-gradient(rgba(255, 255, 255, 0.055) 1px, transparent 1px);
		background-size: 26px 26px;
		mask-image: linear-gradient(180deg, rgba(0, 0, 0, 0.45), rgba(0, 0, 0, 0.12));
	}

	.card {
		position: relative;
		border-radius: 18px;
		overflow: hidden;
		z-index: 1;
		box-shadow:
			0 26px 64px rgba(2, 8, 18, 0.52),
			0 8px 20px rgba(2, 8, 18, 0.34),
			0 0 0 1px rgba(255, 255, 255, 0.22);
	}

	/* Panel 1 (left full height, 838 x 844): Places gallery — exact 3 unclipped card columns + hero banner */
	.card--grid {
		grid-column: 1;
		grid-row: 1 / span 2;
		background: #ffffff;
	}
	.card--grid img {
		position: absolute;
		width: 1434px;
		height: 896.25px;
		left: -306px;
		top: -45px;
		max-width: none;
		display: block;
	}

	/* Panel 2 (top-right, 684 x 356): Full-bleed Alpine route map centered on stops 1..4 */
	.card--trip {
		grid-column: 2;
		grid-row: 1;
		background: #eef2f5;
	}
	.card--trip img {
		position: absolute;
		width: 1305px;
		height: 815.6px;
		left: -434px;
		top: -334px;
		max-width: none;
		display: block;
	}

	/* Panel 3 (bottom-right, 684 x 466): Dark-theme trip photo timeline showing both full photo strips */
	.card--dark {
		grid-column: 2;
		grid-row: 2;
		background: #171717;
	}
	.card--dark img {
		position: absolute;
		width: 886px;
		height: 553.75px;
		left: -193px;
		top: -62px;
		max-width: none;
		display: block;
	}
</style>
</head>
<body>
	<div class="canvas">
		<div class="card card--grid">
			<img src="${grid}" alt="Places gallery" />
		</div>
		<div class="card card--trip">
			<img src="${trip}" alt="Trip route map" />
		</div>
		<div class="card card--dark">
			<img src="${darkTimeline}" alt="Dark-theme trip photo timeline" />
		</div>
	</div>
</body>
</html>`
}

export async function composeHero(browser: Browser): Promise<void> {
	const page = await browser.newPage({ viewport: HERO_VIEWPORT, deviceScaleFactor: 1 })
	try {
		await page.setContent(buildHeroHtml(), { waitUntil: 'load' })
		await page.screenshot({ path: join(SCREENSHOTS_DIR, 'hero.png') })
	} finally {
		await page.close()
	}
}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
	const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH })
	try {
		await composeHero(browser)
	} finally {
		await browser.close()
	}
}
