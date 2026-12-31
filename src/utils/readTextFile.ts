/*!
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/**
 * The text of a file in UTF-8, UTF-16 or, when it is neither, Windows-1252: what Excel writes for
 * "CSV". `File.text()` takes everything for UTF-8 and turns the accents of the others into "�".
 */
export async function readTextFile(file: File): Promise<string> {
	const bytes = new Uint8Array(await file.arrayBuffer())
	if (bytes[0] === 0xFF && bytes[1] === 0xFE) {
		return withoutXmlEncoding(new TextDecoder('utf-16le').decode(bytes))
	}
	if (bytes[0] === 0xFE && bytes[1] === 0xFF) {
		return withoutXmlEncoding(new TextDecoder('utf-16be').decode(bytes))
	}
	try {
		return new TextDecoder('utf-8', { fatal: true }).decode(bytes)
	} catch {
		return withoutXmlEncoding(new TextDecoder('windows-1252').decode(bytes))
	}
}

/** The text is sent as UTF-8, so the encoding that an XML file declares for itself is no longer true. */
function withoutXmlEncoding(text: string): string {
	return text.replace(/^(\s*<\?xml[^>]*?)\s+encoding=(?:"[^"]*"|'[^']*')/, '$1')
}
