/*!
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { DOSSIER_STANDALONE_CSS } from './dossierStyles.ts'

const SAFE_URL_PROTOCOLS = new Set(['http:', 'https:', 'mailto:', 'geo:'])
const PRINT_IMAGE_TIMEOUT_MS = 3500
const PRINT_CLEANUP_FALLBACK_MS = 60_000
const IMAGE_FETCH_CONCURRENCY = 4
const DEFAULT_MAX_EMBED_DIM = 960
const DEFAULT_EMBED_JPEG_QUALITY = 0.8

let activeDossierCleanup: (() => void) | null = null

export function escapeHtml(value: string): string {
	return value
		.replace(/&/g, '&amp;')
		.replace(/</g, '&lt;')
		.replace(/>/g, '&gt;')
		.replace(/"/g, '&quot;')
		.replace(/'/g, '&#39;')
}

export function isEmbeddedImageUri(url: string | null | undefined): url is string {
	return typeof url === 'string' && url.startsWith('data:image/')
}

/**
 * Splits a gallery into balanced rows (up to 4 photos per row) avoiding lonely trailing 1-photo
 * rows (e.g. 5 -> 3+2, 6 -> 3+3, 9 -> 4+3+2) so print pagination breaks cleanly between rows.
 */
export function chunkBalancedRows<T>(items: readonly T[], maxPerRow = 4): T[][] {
	const total = items.length
	if (total === 0) {
		return []
	}
	if (total <= maxPerRow) {
		return [[...items]]
	}
	if (maxPerRow === 4 && total === 6) {
		return [items.slice(0, 3), items.slice(3, 6)]
	}
	const rows: T[][] = []
	let index = 0
	while (index < total) {
		const remaining = total - index
		if (maxPerRow === 4 && remaining === 5) {
			rows.push(items.slice(index, index + 3))
			rows.push(items.slice(index + 3, index + 5))
			break
		}
		if (maxPerRow === 4 && remaining === 6 && rows.length > 0) {
			rows.push(items.slice(index, index + 3))
			rows.push(items.slice(index + 3, index + 6))
			break
		}
		rows.push(items.slice(index, index + maxPerRow))
		index += maxPerRow
	}
	return rows
}

/** Returns the trimmed URL when its scheme is safe for links in exported HTML, else null. */
export function safeHref(raw: string | null | undefined): string | null {
	if (raw === null || raw === undefined) {
		return null
	}
	const trimmed = raw.trim()
	if (trimmed === '') {
		return null
	}
	try {
		const parsed = new URL(trimmed)
		return SAFE_URL_PROTOCOLS.has(parsed.protocol) ? parsed.href : null
	} catch {
		return null
	}
}

function renderInlineMarkdown(escapedText: string): string {
	const codeTokens: string[] = []
	let out = escapedText.replace(/`([^`]+)`/g, (_match, code: string) => {
		const index = codeTokens.push(`<code>${code}</code>`) - 1
		return `\uE000CODE${index}\uE001`
	})

	// Markdown links: [label](url) — allow one level of balanced parens (e.g. Wikipedia URLs)
	// and unescape &amp; before URL validation.
	out = out.replace(/\[([^\]]+)\]\(((?:[^()\s]+|\([^()\s]*\))+)\)/g, (_match, label: string, rawUrl: string) => {
		const unescapedUrl = rawUrl.replace(/&amp;/g, '&')
		const href = safeHref(unescapedUrl)
		if (href === null) {
			return label
		}
		return `<a href="${escapeHtml(href)}" target="_blank" rel="noopener noreferrer">${label}</a>`
	})

	out = out.replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>')
	out = out.replace(/__([^_]+)__/g, '<strong>$1</strong>')
	out = out.replace(/(?<!\*)\*([^*]+)\*(?!\*)/g, '<em>$1</em>')

	return out.replace(/\uE000CODE(\d+)\uE001/g, (_match, idx: string) => codeTokens[Number(idx)] ?? '')
}

/**
 * Renders Markdown notes into safe, sanitized HTML (all raw HTML in input is escaped).
 */
export function renderMarkdownHtml(markdown: string): string {
	const normalized = markdown.replace(/\r\n?/g, '\n').trim()
	if (normalized === '') {
		return ''
	}

	const lines = normalized.split('\n')
	const blocks: string[] = []
	let i = 0

	while (i < lines.length) {
		const line = lines[i] ?? ''
		if (line.trim() === '') {
			i++
			continue
		}

		// Heading (# .. ###)
		const headingMatch = /^(#{1,4})\s+(.+)$/.exec(line.trim())
		if (headingMatch !== null && headingMatch[1] !== undefined && headingMatch[2] !== undefined) {
			const level = Math.min(headingMatch[1].length + 2, 6)
			blocks.push(`<h${level}>${renderInlineMarkdown(escapeHtml(headingMatch[2].trim()))}</h${level}>`)
			i++
			continue
		}

		// Blockquote
		if (/^>\s?/.test(line.trim())) {
			const quoteLines: string[] = []
			while (i < lines.length && /^>\s?/.test((lines[i] ?? '').trim())) {
				quoteLines.push((lines[i] ?? '').trim().replace(/^>\s?/, ''))
				i++
			}
			const inner = quoteLines.map((entry) => renderInlineMarkdown(escapeHtml(entry))).join('<br>')
			blocks.push(`<blockquote>${inner}</blockquote>`)
			continue
		}

		// Unordered list
		if (/^[-*+]\s+/.test(line.trim())) {
			const items: string[] = []
			while (i < lines.length && /^[-*+]\s+/.test((lines[i] ?? '').trim())) {
				const text = (lines[i] ?? '').trim().replace(/^[-*+]\s+/, '')
				items.push(`<li>${renderInlineMarkdown(escapeHtml(text))}</li>`)
				i++
			}
			blocks.push(`<ul>${items.join('')}</ul>`)
			continue
		}

		// Ordered list
		if (/^\d+\.\s+/.test(line.trim())) {
			const items: string[] = []
			while (i < lines.length && /^\d+\.\s+/.test((lines[i] ?? '').trim())) {
				const text = (lines[i] ?? '').trim().replace(/^\d+\.\s+/, '')
				items.push(`<li>${renderInlineMarkdown(escapeHtml(text))}</li>`)
				i++
			}
			blocks.push(`<ol>${items.join('')}</ol>`)
			continue
		}

		// Paragraph (consecutive non-empty plain lines)
		const paraLines: string[] = []
		while (
			i < lines.length
			&& (lines[i] ?? '').trim() !== ''
			&& !/^(#{1,4}\s+|>\s?|[-*+]\s+|\d+\.\s+)/.test((lines[i] ?? '').trim())
		) {
			paraLines.push(lines[i] ?? '')
			i++
		}
		const content = paraLines.map((entry) => renderInlineMarkdown(escapeHtml(entry))).join('<br>')
		blocks.push(`<p>${content}</p>`)
	}

	return blocks.join('\n')
}

/** Builds a clean ASCII download filename like `alps-road-trip.html`. */
export function exportFilename(name: string, extension: string, fallback = 'export'): string {
	const folded = name
		.normalize('NFKD')
		.replace(/[\u0300-\u036f]/g, '')
		.toLowerCase()
		.replace(/[^a-z0-9]+/g, '-')
		.replace(/^-+|-+$/g, '')
	const stem = (folded === '' ? fallback : folded).slice(0, 80)
	const cleanExt = extension.replace(/^\.+/, '')
	return `${stem}.${cleanExt}`
}

export function downloadTextFile(content: string, filename: string, mimeType: string): void {
	const blob = new Blob([content], { type: mimeType })
	const url = URL.createObjectURL(blob)
	try {
		const link = document.createElement('a')
		link.href = url
		link.download = filename
		link.style.display = 'none'
		document.body.appendChild(link)
		link.click()
		link.remove()
	} finally {
		window.setTimeout(() => URL.revokeObjectURL(url), 1000)
	}
}

/** Captures the first canvas inside `root` as a PNG data URL; returns null if unavailable or tainted. */
export function captureCanvasPng(root: HTMLElement | null | undefined): string | null {
	if (!root) {
		return null
	}
	const canvas = root instanceof HTMLCanvasElement ? root : root.querySelector('canvas')
	if (!(canvas instanceof HTMLCanvasElement) || canvas.width === 0 || canvas.height === 0) {
		return null
	}
	try {
		const dataUrl = canvas.toDataURL('image/png')
		return dataUrl.startsWith('data:image/') ? dataUrl : null
	} catch {
		return null
	}
}

/**
 * Fetches a same-origin image preview and re-encodes it as a compact JPEG data URI
 * so standalone offline HTML exports stay portable and reasonably sized.
 */
export async function imageUrlToDataUri(
	url: string,
	maxDimension = DEFAULT_MAX_EMBED_DIM,
	quality = DEFAULT_EMBED_JPEG_QUALITY,
): Promise<string | null> {
	if (url.startsWith('data:image/')) {
		return url
	}
	try {
		const response = await fetch(url, { credentials: 'same-origin' })
		if (!response.ok) {
			return null
		}
		const blob = await response.blob()
		if (!blob.type.startsWith('image/')) {
			return null
		}
		const resized = await resizeImageBlob(blob, maxDimension, quality)
		if (resized !== null) {
			return resized
		}
		return await blobToDataUrl(blob)
	} catch {
		return null
	}
}

function blobToDataUrl(blob: Blob): Promise<string | null> {
	return new Promise((resolve) => {
		const reader = new FileReader()
		reader.onload = () => resolve(typeof reader.result === 'string' ? reader.result : null)
		reader.onerror = () => resolve(null)
		reader.readAsDataURL(blob)
	})
}

function resizeImageBlob(blob: Blob, maxDimension: number, quality: number): Promise<string | null> {
	if (typeof URL.createObjectURL !== 'function') {
		return Promise.resolve(null)
	}
	return new Promise((resolve) => {
		const objectUrl = URL.createObjectURL(blob)
		const img = new Image()
		img.onload = () => {
			URL.revokeObjectURL(objectUrl)
			try {
				const scale = Math.min(1, maxDimension / Math.max(img.naturalWidth || 1, img.naturalHeight || 1))
				const width = Math.max(1, Math.round((img.naturalWidth || 1) * scale))
				const height = Math.max(1, Math.round((img.naturalHeight || 1) * scale))
				const canvas = document.createElement('canvas')
				canvas.width = width
				canvas.height = height
				const ctx = canvas.getContext('2d')
				if (!ctx) {
					resolve(null)
					return
				}
				ctx.drawImage(img, 0, 0, width, height)
				const dataUrl = canvas.toDataURL('image/jpeg', quality)
				resolve(dataUrl.startsWith('data:image/') ? dataUrl : null)
			} catch {
				resolve(null)
			}
		}
		img.onerror = () => {
			URL.revokeObjectURL(objectUrl)
			resolve(null)
		}
		img.src = objectUrl
	})
}

/**
 * Resolves a map of logical image keys -> preview URLs into compact data URIs with bounded concurrency.
 */
export async function resolveImageDataUris(
	entries: ReadonlyArray<readonly [string, string]>,
	maxDimension = DEFAULT_MAX_EMBED_DIM,
	quality = DEFAULT_EMBED_JPEG_QUALITY,
): Promise<Map<string, string>> {
	const results = new Map<string, string>()
	if (entries.length === 0) {
		return results
	}
	let cursor = 0
	const workerCount = Math.min(IMAGE_FETCH_CONCURRENCY, entries.length)
	const workers = Array.from({ length: workerCount }, async () => {
		while (cursor < entries.length) {
			const current = entries[cursor++]
			if (current === undefined) {
				break
			}
			const [key, url] = current
			const dataUri = await imageUrlToDataUri(url, maxDimension, quality)
			if (dataUri !== null) {
				results.set(key, dataUri)
			}
		}
	})
	await Promise.all(workers)
	return results
}

export function wrapStandaloneHtml(title: string, bodyHtml: string, lang = document.documentElement.lang || 'en'): string {
	return `<!DOCTYPE html>
<html lang="${escapeHtml(lang)}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>${escapeHtml(title)}</title>
<style>${DOSSIER_STANDALONE_CSS}</style>
</head>
<body>
${bodyHtml}
</body>
</html>
`
}

function waitForImages(container: HTMLElement): Promise<void> {
	const images = [...container.querySelectorAll('img')]
	if (images.length === 0) {
		return Promise.resolve()
	}
	return Promise.all(images.map((img) => {
		if (img.complete) {
			return Promise.resolve()
		}
		return new Promise<void>((resolve) => {
			let timer = 0
			const done = (): void => {
				window.clearTimeout(timer)
				img.removeEventListener('load', done)
				img.removeEventListener('error', done)
				resolve()
			}
			timer = window.setTimeout(done, PRINT_IMAGE_TIMEOUT_MS)
			img.addEventListener('load', done)
			img.addEventListener('error', done)
		})
	})).then(() => undefined)
}

/**
 * Mounts a dedicated print-only dossier container at the root of `document.body`,
 * sets the page title so browsers default "Save as PDF" to the trip/place name,
 * triggers `window.print()`, and cleans up afterwards.
 */
export async function printHtmlDossier(bodyHtml: string, documentTitle: string): Promise<void> {
	activeDossierCleanup?.()

	const container = document.createElement('div')
	container.className = 'tripbook-dossier-print'
	container.setAttribute('aria-hidden', 'true')
	container.innerHTML = bodyHtml
	document.body.appendChild(container)

	const previousTitle = document.title
	let cleaned = false
	let fallbackTimer: number | null = null

	const cleanup = (): void => {
		if (cleaned) {
			return
		}
		cleaned = true
		if (fallbackTimer !== null) {
			window.clearTimeout(fallbackTimer)
			fallbackTimer = null
		}
		window.removeEventListener('afterprint', cleanup)
		document.documentElement.classList.remove('tripbook-printing-dossier')
		document.body.classList.remove('tripbook-printing-dossier')
		document.title = previousTitle
		container.remove()
		if (activeDossierCleanup === cleanup) {
			activeDossierCleanup = null
		}
	}

	activeDossierCleanup = cleanup
	await waitForImages(container)

	document.documentElement.classList.add('tripbook-printing-dossier')
	document.body.classList.add('tripbook-printing-dossier')
	if (documentTitle.trim() !== '') {
		document.title = documentTitle.trim()
	}
	window.addEventListener('afterprint', cleanup, { once: true })

	try {
		window.print()
	} finally {
		// Desktop browsers finish window.print() synchronously after afterprint; clean up on next tick
		// so mobile browsers that return asynchronously still get afterprint or clean up safely.
		if (!cleaned) {
			fallbackTimer = window.setTimeout(cleanup, PRINT_CLEANUP_FALLBACK_MS)
		}
	}
}

export function formatIsoToday(date = new Date()): string {
	const year = date.getFullYear()
	const month = String(date.getMonth() + 1).padStart(2, '0')
	const day = String(date.getDate()).padStart(2, '0')
	return `${year}-${month}-${day}`
}
