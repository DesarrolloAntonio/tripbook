/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { translate, translatePlural } from '@nextcloud/l10n'

/**
 * The translations of the app, as plain text.
 *
 * `@nextcloud/l10n` returns HTML by default: it turns the `&`, `<` and `>` of a variable into
 * entities and strips what looks like markup. The app only ever renders translations as text
 * (interpolations, attributes, toasts), where a place named "Fish & Chips" would read
 * "Fish &amp; Chips". So nothing is escaped here; never hand these strings to `v-html`.
 */
const PLAIN_TEXT = { escape: false, sanitize: false }

type Variables = Record<string, string | number>

export function t(app: string, text: string, variables?: Variables): string {
	return translate(app, text, variables, undefined, PLAIN_TEXT)
}

export function n(app: string, singular: string, plural: string, count: number, variables?: Variables): string {
	return translatePlural(app, singular, plural, count, variables, PLAIN_TEXT)
}
