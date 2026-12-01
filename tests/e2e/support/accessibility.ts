/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Page } from '@playwright/test'

import AxeBuilder from '@axe-core/playwright'
import { expect } from '@playwright/test'

const BLOCKING_IMPACTS = ['serious', 'critical']

/** The serious or critical violations of WCAG A and AA in the part of the page matching `scope`, each named by its rule and the elements it hits. */
export async function blockingViolations(page: Page, scope: string): Promise<string[]> {
	const { violations } = await new AxeBuilder({ page })
		.include(scope)
		.withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'])
		.analyze()
	return violations
		.filter((violation) => BLOCKING_IMPACTS.includes(violation.impact ?? ''))
		.map((violation) => `${violation.id}: ${violation.nodes.map((node) => node.target.join(' ')).join(' | ')}`)
}

/** How long a fading dialog may take to be fully drawn on a slow machine. */
const SETTLE_TIMEOUT_MS = 10_000

/**
 * Checks until the page has settled: a dialog that is still fading in is half transparent, and
 * its text then fails the colour contrast check (seen on GitHub's runners, where the fade may not
 * even have started when the check first runs). A real violation still fails after the timeout.
 */
export async function expectAccessible(page: Page, scope: string): Promise<void> {
	await expect.poll(() => blockingViolations(page, scope), { timeout: SETTLE_TIMEOUT_MS }).toEqual([])
}
