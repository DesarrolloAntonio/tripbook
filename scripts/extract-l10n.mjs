/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/*
 * Keeps the Spanish translation in step with the source.
 *
 *   node scripts/extract-l10n.mjs          lists the source strings l10n/es.json lacks (exit code 1 if any)
 *                                          and regenerates l10n/es.js from l10n/es.json
 *
 * l10n/es.json is the file to edit; l10n/es.js is the same data in the format Nextcloud loads in the browser.
 */

import { readdirSync, readFileSync, writeFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import process from 'node:process'
import { fileURLToPath } from 'node:url'

const APP_ROOT = join(dirname(fileURLToPath(import.meta.url)), '..')
const BROWSER_FILE = join(APP_ROOT, 'l10n', 'es.js')

const STRING_LITERAL = String.raw`(?:'((?:[^'\\]|\\.)*)'|"((?:[^"\\]|\\.)*)")`
const SEPARATOR = String.raw`\s*,\s*`

/** Where each language keeps its translated calls, and the pattern of a call with its one or two strings. */
const SOURCES = [
	{
		directory: 'src',
		extensions: ['.vue', '.ts'],
		singular: new RegExp(String.raw`(?<![\w.])t\(\s*'tripbook'${SEPARATOR}${STRING_LITERAL}`, 'g'),
		plural: new RegExp(String.raw`(?<![\w.])n\(\s*'tripbook'${SEPARATOR}${STRING_LITERAL}${SEPARATOR}${STRING_LITERAL}`, 'g'),
	},
	{
		directory: 'lib',
		extensions: ['.php'],
		singular: new RegExp(String.raw`->t\(\s*${STRING_LITERAL}`, 'g'),
		plural: new RegExp(String.raw`->n\(\s*${STRING_LITERAL}${SEPARATOR}${STRING_LITERAL}`, 'g'),
	},
]

/** The plural rule of Nextcloud's own Spanish files, which tell "1 million" from other plurals. */
const PLURAL_FORM = 'nplurals=3; plural=n == 1 ? 0 : n != 0 && n % 1000000 == 0 ? 1 : 2;'

function filesBelow(directory, extensions) {
	return readdirSync(directory, { recursive: true, withFileTypes: true })
		.filter((entry) => entry.isFile() && extensions.some((extension) => entry.name.endsWith(extension)))
		.map((entry) => join(entry.parentPath, entry.name))
}

/** The text of a matched string literal, without the escapes of its quote characters. */
function unquote(single, double) {
	return (single ?? double).replace(/\\(['"\\])/g, '$1')
}

/** The key Nextcloud uses for a string with plural forms. */
export function pluralKey(singular, plural) {
	return `_${singular}_::_${plural}_`
}

/** Every string the app translates, as the keys of l10n/es.json. */
export function extractSourceKeys(appRoot = APP_ROOT) {
	const keys = new Set()
	for (const { directory, extensions, singular, plural } of SOURCES) {
		for (const file of filesBelow(join(appRoot, directory), extensions)) {
			const content = readFileSync(file, 'utf8')
			for (const [, one, oneDouble] of content.matchAll(singular)) {
				keys.add(unquote(one, oneDouble))
			}
			for (const [, one, oneDouble, many, manyDouble] of content.matchAll(plural)) {
				keys.add(pluralKey(unquote(one, oneDouble), unquote(many, manyDouble)))
			}
		}
	}
	return [...keys]
}

export function readTranslations(appRoot = APP_ROOT) {
	return JSON.parse(readFileSync(join(appRoot, 'l10n', 'es.json'), 'utf8')).translations
}

export function untranslatedKeys(appRoot = APP_ROOT) {
	const translations = readTranslations(appRoot)
	return extractSourceKeys(appRoot).filter((key) => !translations[key])
}

function renderBrowserFile(translations) {
	const entries = Object.entries(translations).map(([key, value]) => `    ${JSON.stringify(key)} : ${JSON.stringify(value)}`)
	return `OC.L10N.register(\n    "tripbook",\n    {\n${entries.join(',\n')}\n},\n${JSON.stringify(PLURAL_FORM)});\n`
}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
	const missing = untranslatedKeys()
	writeFileSync(BROWSER_FILE, renderBrowserFile(readTranslations()))
	if (missing.length > 0) {
		process.stderr.write(`Untranslated strings:\n${missing.map((key) => `  ${JSON.stringify(key)}`).join('\n')}\n`)
		process.exitCode = 1
	}
}
