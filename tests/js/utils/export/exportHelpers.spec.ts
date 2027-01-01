/*!
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { afterEach, describe, expect, it, vi } from 'vitest'
import {
	captureCanvasPng,
	downloadTextFile,
	escapeHtml,
	exportFilename,
	printHtmlDossier,
	renderMarkdownHtml,
	resolveImageDataUris,
	safeHref,
	wrapStandaloneHtml,
} from '../../../../src/utils/export/exportHelpers.ts'

describe('exportHelpers', () => {
	afterEach(() => {
		vi.restoreAllMocks()
		document.body.innerHTML = ''
		document.body.className = ''
	})

	it('escapes HTML special characters safely', () => {
		expect(escapeHtml('<script>alert("x" & \'y\')</script>'))
			.toBe('&lt;script&gt;alert(&quot;x&quot; &amp; &#39;y&#39;)&lt;/script&gt;')
	})

	it('allows only safe URL protocols in safeHref', () => {
		expect(safeHref('https://example.com/a?b=1&c=2')).toBe('https://example.com/a?b=1&c=2')
		expect(safeHref('http://example.com')).toBe('http://example.com/')
		expect(safeHref('mailto:test@example.com')).toBe('mailto:test@example.com')
		expect(safeHref('geo:40.4168,-3.7038')).toBe('geo:40.4168,-3.7038')
		expect(safeHref('javascript:alert(1)')).toBeNull()
		expect(safeHref('data:text/html,<script>alert(1)</script>')).toBeNull()
		expect(safeHref('   ')).toBeNull()
		expect(safeHref(null)).toBeNull()
	})

	it('renders Markdown while escaping raw HTML and stripping unsafe links', () => {
		const html = renderMarkdownHtml([
			'# Packing <script>x</script>',
			'',
			'Bring **passport** and *adapter* (`EU`).',
			'',
			'- [Good](https://example.com/info?a=1&b=2)',
			'- [Bad](javascript:alert(1))',
			'',
			'> Early flight!',
		].join('\n'))

		expect(html).not.toContain('<script>')
		expect(html).toContain('&lt;script&gt;x&lt;/script&gt;')
		expect(html).toContain('<strong>passport</strong>')
		expect(html).toContain('<em>adapter</em>')
		expect(html).toContain('<code>EU</code>')
		expect(html).toContain('<a href="https://example.com/info?a=1&amp;b=2" target="_blank" rel="noopener noreferrer">Good</a>')
		expect(html).not.toContain('javascript:')
		expect(html).toContain('<li>Bad</li>')
		expect(html).toContain('<blockquote>Early flight!</blockquote>')
	})

	it('builds clean ASCII filenames folding accents', () => {
		expect(exportFilename('Viaje a España & Portugal!', 'html', 'trip')).toBe('viaje-a-espana-portugal.html')
		expect(exportFilename('   ', '.md', 'place')).toBe('place.md')
	})

	it('wraps standalone HTML without script tags', () => {
		const html = wrapStandaloneHtml('Alps <Test>', '<article>Body</article>', 'es')
		expect(html).toContain('<!DOCTYPE html>')
		expect(html).toContain('<html lang="es">')
		expect(html).toContain('<title>Alps &lt;Test&gt;</title>')
		expect(html).not.toContain('<script')
	})

	it('mounts print dossier, updates document title during window.print and cleans up on afterprint', async () => {
		document.title = 'Tripbook - Nextcloud'
		let seenClass = false
		let seenTitle = ''
		let seenDossier = false

		const printSpy = vi.spyOn(window, 'print').mockImplementation(() => {
			seenClass = document.body.classList.contains('tripbook-printing-dossier')
			seenTitle = document.title
			seenDossier = document.querySelector('.tripbook-dossier-print .tb-dossier') !== null
			window.dispatchEvent(new Event('afterprint'))
		})

		await printHtmlDossier('<article class="tb-dossier"><h1>Alps</h1></article>', 'Alps Road Trip')

		expect(printSpy).toHaveBeenCalledTimes(1)
		expect(seenClass).toBe(true)
		expect(seenTitle).toBe('Alps Road Trip')
		expect(seenDossier).toBe(true)
		expect(document.body.classList.contains('tripbook-printing-dossier')).toBe(false)
		expect(document.title).toBe('Tripbook - Nextcloud')
		expect(document.querySelector('.tripbook-dossier-print')).toBeNull()
	})

	it('renders ordered lists, Wikipedia links with parentheses, and empty markdown cleanly', () => {
		expect(renderMarkdownHtml('   ')).toBe('')
		const html = renderMarkdownHtml([
			'1. First __bold__ step',
			'2. Visit [Paris (Texas)](https://en.wikipedia.org/wiki/Paris_(Texas))',
		].join('\n'))
		expect(html).toContain('<ol><li>First <strong>bold</strong> step</li>')
		expect(html).toContain('href="https://en.wikipedia.org/wiki/Paris_(Texas)"')
	})

	it('captures canvas PNG safely and returns null for missing, empty or tainted canvases', () => {
		expect(captureCanvasPng(null)).toBeNull()
		const div = document.createElement('div')
		expect(captureCanvasPng(div)).toBeNull()

		const canvas = document.createElement('canvas')
		canvas.width = 0
		canvas.height = 0
		div.appendChild(canvas)
		expect(captureCanvasPng(div)).toBeNull()

		canvas.width = 200
		canvas.height = 100
		vi.spyOn(canvas, 'toDataURL').mockReturnValue('data:image/png;base64,OK')
		expect(captureCanvasPng(div)).toBe('data:image/png;base64,OK')

		vi.spyOn(canvas, 'toDataURL').mockImplementation(() => {
			throw new Error('tainted')
		})
		expect(captureCanvasPng(canvas)).toBeNull()
	})

	it('downloads a text file via object URL and revokes it', () => {
		const createUrl = vi.fn(() => 'blob:tripbook-test')
		const revokeUrl = vi.fn()
		vi.stubGlobal('URL', { ...URL, createObjectURL: createUrl, revokeObjectURL: revokeUrl })
		const clickSpy = vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(() => {})

		downloadTextFile('# Hello', 'trip.md', 'text/markdown')

		expect(createUrl).toHaveBeenCalledTimes(1)
		expect(clickSpy).toHaveBeenCalledTimes(1)
		vi.unstubAllGlobals()
	})

	it('resolves image data URIs, passing through existing data URIs and skipping failures', async () => {
		expect((await resolveImageDataUris([])).size).toBe(0)

		const fetchMock = vi.fn()
			.mockResolvedValueOnce({ ok: false })
			.mockRejectedValueOnce(new Error('network'))
		vi.stubGlobal('fetch', fetchMock)

		const resolved = await resolveImageDataUris([
			['inline', 'data:image/png;base64,INLINE'],
			['notfound', '/missing.jpg'],
			['boom', '/boom.jpg'],
		])

		expect(resolved.get('inline')).toBe('data:image/png;base64,INLINE')
		expect(resolved.has('notfound')).toBe(false)
		expect(resolved.has('boom')).toBe(false)
		vi.unstubAllGlobals()
	})
})
