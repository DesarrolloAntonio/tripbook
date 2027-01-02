/*!
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { afterEach, describe, expect, it, vi } from 'vitest'
import {
	buildRouteSilhouetteSvg,
	captureCanvasPng,
	chunkBalancedRows,
	downloadTextFile,
	escapeHtml,
	exportFilename,
	isEmbeddedImageUri,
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
		const appRoot = document.createElement('div')
		appRoot.id = 'content'
		appRoot.textContent = 'Live app view'
		document.body.appendChild(appRoot)

		let seenBodyClass = false
		let seenHtmlClass = false
		let seenTitle = ''
		let dossierCount = 0
		let seenPageRule = false

		const printSpy = vi.spyOn(window, 'print').mockImplementation(() => {
			seenBodyClass = document.body.classList.contains('tripbook-printing-dossier')
			seenHtmlClass = document.documentElement.classList.contains('tripbook-printing-dossier')
			seenTitle = document.title
			dossierCount = document.querySelectorAll('body > .tripbook-dossier-print .tb-dossier').length
			seenPageRule = (document.getElementById('tripbook-dossier-page-rules')?.textContent?.includes('margin: 14mm') ?? false)
				&& (document.getElementById('tripbook-dossier-page-rules')?.textContent?.includes('@page tripbook-cover') ?? false)
			window.dispatchEvent(new Event('afterprint'))
		})

		await printHtmlDossier('<article class="tb-dossier"><h1>Alps</h1></article>', 'Alps Road Trip')

		expect(printSpy).toHaveBeenCalledTimes(1)
		expect(seenBodyClass).toBe(true)
		expect(seenHtmlClass).toBe(true)
		expect(seenTitle).toBe('Alps Road Trip')
		expect(dossierCount).toBe(1)
		expect(seenPageRule).toBe(true)
		expect(document.body.classList.contains('tripbook-printing-dossier')).toBe(false)
		expect(document.documentElement.classList.contains('tripbook-printing-dossier')).toBe(false)
		expect(document.title).toBe('Tripbook - Nextcloud')
		expect(document.querySelector('.tripbook-dossier-print')).toBeNull()
		expect(document.getElementById('tripbook-dossier-page-rules')).toBeNull()
	})

	it('isolates Nextcloud app chrome in print CSS so only the dossier prints', () => {
		const printScss = readFileSync(resolve('src/styles/print.scss'), 'utf8')
		const dossierScss = readFileSync(resolve('src/styles/dossierPrint.scss'), 'utf8')
		const mainTs = readFileSync(resolve('src/main.ts'), 'utf8')

		// print.scss must not force #content to display:block when printing a dossier.
		expect(printScss).toContain('body:not(.tripbook-printing-dossier) #content')
		// dossierPrint.scss must explicitly hide Nextcloud shell and #content under tripbook-printing-dossier.
		expect(dossierScss).toContain('body.tripbook-printing-dossier > *:not(.tripbook-dossier-print)')
		expect(dossierScss).toContain('body.tripbook-printing-dossier #content')
		// dossierPrint.scss must load after print.scss.
		expect(mainTs.indexOf('./styles/dossierPrint.scss')).toBeGreaterThan(mainTs.indexOf('./styles/print.scss'))
		// Editorial print layout contract: 14mm margins on normal pages, full-bleed single A4 cover, coherent day openers.
		expect(dossierScss).toContain('margin: 14mm;')
		expect(dossierScss).toContain('@page tripbook-cover')
		expect(dossierScss).toContain('height: 296.5mm;')
		expect(dossierScss).toContain('max-height: 296.5mm;')
		expect(dossierScss).toContain('.tb-day-opener')
		expect(dossierScss).toContain('break-after: avoid;')
	})

	it('chunks photo galleries into balanced rows without lonely trailing 1-photo rows', () => {
		expect(chunkBalancedRows([])).toEqual([])
		expect(chunkBalancedRows([1])).toEqual([[1]])
		expect(chunkBalancedRows([1, 2])).toEqual([[1, 2]])
		expect(chunkBalancedRows([1, 2, 3])).toEqual([[1, 2, 3]])
		expect(chunkBalancedRows([1, 2, 3, 4])).toEqual([[1, 2, 3, 4]])
		expect(chunkBalancedRows([1, 2, 3, 4, 5])).toEqual([[1, 2, 3], [4, 5]])
		expect(chunkBalancedRows([1, 2, 3, 4, 5, 6])).toEqual([[1, 2, 3], [4, 5, 6]])
		expect(chunkBalancedRows([1, 2, 3, 4, 5, 6, 7])).toEqual([[1, 2, 3, 4], [5, 6, 7]])
		expect(chunkBalancedRows([1, 2, 3, 4, 5, 6, 7, 8, 9])).toEqual([[1, 2, 3, 4], [5, 6, 7], [8, 9]])
		expect(isEmbeddedImageUri('data:image/jpeg;base64,abc')).toBe(true)
		expect(isEmbeddedImageUri('/ocs/v2.php/preview')).toBe(false)
		expect(isEmbeddedImageUri(null)).toBe(false)
	})

	it('builds an inline SVG route silhouette from route coordinates and returns null when fewer than 2 points', () => {
		expect(buildRouteSilhouetteSvg([])).toBeNull()
		expect(buildRouteSilhouetteSvg([[[-3.7, 40.4]]])).toBeNull()

		const svg = buildRouteSilhouetteSvg([
			[[-3.7038, 40.4168], [-4.7245, 41.6523], [-3.8099, 43.4623]],
		])
		expect(svg).not.toBeNull()
		expect(svg).toContain('<svg class="tb-cover-route__svg"')
		expect(svg).toContain('<path d="M ')
		expect(svg).toContain('<circle ')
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
