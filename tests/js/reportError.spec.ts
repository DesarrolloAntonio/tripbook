/*!
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { readFileSync } from 'node:fs'
import { join } from 'node:path'
import { cwd } from 'node:process'
import { describe, expect, it } from 'vitest'
import { ApiError } from '../../src/api/http.ts'
import { importProblem, KNOWN_IMPORT_PROBLEMS } from '../../src/reportError.ts'

/** A PHP file with its `' . self::NUMBER . '` replaced by the number. */
function serverSource(name: string): string {
	const source = readFileSync(join(cwd(), 'lib/Service', name), 'utf8')
	return source.replace(/' \. self::(\w+) \. '/g, (_, constant: string) => source.match(new RegExp(`const int ${constant} = (\\d+);`))?.[1] ?? constant)
}

describe('importProblem', () => {
	it('knows texts that the server still answers', () => {
		const source = serverSource('PlaceImportParser.php') + serverSource('GpxImporter.php')
		expect(KNOWN_IMPORT_PROBLEMS.filter((text) => !source.includes(text))).toEqual([])
	})

	it('falls back for any other failure', () => {
		expect(importProblem(new ApiError(400, undefined, undefined, { xml: 'No waypoints found in this GPX file' }), 'Failed')).toBe('This GPX file has no waypoints.')
		expect(importProblem(new ApiError(400, undefined, undefined, { content: 'No saved places found in this archive' }), 'Failed')).toContain('Maps (your places)')
		expect(importProblem(new ApiError(400, undefined, undefined, { content: 'Archive contains too many entries (maximum 200)' }), 'Failed')).toContain('200')
		expect(importProblem(new ApiError(400, undefined, undefined, { xml: 'toString' }), 'Failed')).toBe('Failed')
		expect(importProblem(new ApiError(500), 'Failed')).toBe('Failed')
		expect(importProblem(new Error('offline'), 'Failed')).toBe('Failed')
	})
})
