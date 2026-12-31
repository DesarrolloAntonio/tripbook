/*!
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'
import { readTextFile } from '../../../src/utils/readTextFile.ts'

function fileOf(bytes: number[]): File {
	return { arrayBuffer: () => Promise.resolve(new Uint8Array(bytes).buffer) } as File
}

function latin1(text: string): number[] {
	return [...text].map((char) => char.charCodeAt(0))
}

function utf16(text: string, littleEndian: boolean): number[] {
	return [...`\uFEFF${text}`].flatMap((char) => {
		const code = char.charCodeAt(0)
		return littleEndian ? [code & 0xFF, code >> 8] : [code >> 8, code & 0xFF]
	})
}

describe('readTextFile', () => {
	it('reads UTF-8 with and without a byte order mark', async () => {
		const bytes = [...new TextEncoder().encode('Nombre\nCañón 日本')]
		expect(await readTextFile(fileOf(bytes))).toBe('Nombre\nCañón 日本')
		expect(await readTextFile(fileOf([0xEF, 0xBB, 0xBF, ...bytes]))).toBe('Nombre\nCañón 日本')
	})

	it('reads the Windows-1252 that Excel saves', async () => {
		expect(await readTextFile(fileOf([...latin1('Cañón '), 0x80]))).toBe('Cañón €')
	})

	it('reads UTF-16 in both byte orders', async () => {
		expect(await readTextFile(fileOf(utf16('Cañón', true)))).toBe('Cañón')
		expect(await readTextFile(fileOf(utf16('Cañón', false)))).toBe('Cañón')
	})

	it('drops the XML encoding only when the text was converted', async () => {
		const xml = '<?xml version="1.0" encoding="ISO-8859-1"?><gpx><name>Cañón</name></gpx>'
		expect(await readTextFile(fileOf(latin1(xml)))).toBe('<?xml version="1.0"?><gpx><name>Cañón</name></gpx>')
		const utf8 = '<?xml version="1.0" encoding="UTF-8"?><gpx><name>Cañón</name></gpx>'
		expect(await readTextFile(fileOf([...new TextEncoder().encode(utf8)]))).toBe(utf8)
	})
})
