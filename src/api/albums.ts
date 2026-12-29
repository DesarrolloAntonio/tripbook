/*!
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { TripPhotoFile } from './types.ts'

import { getCurrentUser } from '@nextcloud/auth'
import axios, { isAxiosError } from '@nextcloud/axios'
import { generateRemoteUrl } from '@nextcloud/router'

/** An album of the Photos app. */
export interface Album {
	name: string
	count: number
}

const DAV = 'DAV:'
const OWNCLOUD = 'http://owncloud.org/ns'
const NEXTCLOUD = 'http://nextcloud.org/ns'

// Photos has no OCS API for albums: they are WebDAV collections of the user.
function albumsUrl(): string {
	return `${generateRemoteUrl('dav')}/photos/${encodeURIComponent(getCurrentUser()?.uid ?? '')}/albums/`
}

function filesUrl(relativePath: string): string {
	const uid = encodeURIComponent(getCurrentUser()?.uid ?? '')
	const encodedPath = relativePath
		.split('/')
		.filter((segment) => segment !== '')
		.map((segment) => encodeURIComponent(segment))
		.join('/')
	return `${generateRemoteUrl('dav')}/files/${uid}/${encodedPath}`
}

/** The children of `url` (its own entry left out), as their href and props. */
async function propfind(url: string, props: string): Promise<{ href: string, prop: Element }[]> {
	const { data } = await axios.request<string>({
		method: 'PROPFIND',
		url,
		headers: { Depth: '1', 'Content-Type': 'application/xml' },
		data: `<?xml version="1.0"?><d:propfind xmlns:d="${DAV}" xmlns:oc="${OWNCLOUD}" xmlns:nc="${NEXTCLOUD}"><d:prop>${props}</d:prop></d:propfind>`,
		responseType: 'text',
	})
	// The server encodes hrefs its own way (an "@" stays as is): paths are compared decoded.
	const ownPath = decodeURIComponent(new URL(url, window.location.origin).pathname)
	return [...new DOMParser().parseFromString(data, 'application/xml').getElementsByTagNameNS(DAV, 'response')]
		.map((response) => ({
			href: decodeURIComponent(response.getElementsByTagNameNS(DAV, 'href')[0]?.textContent ?? ''),
			prop: response.getElementsByTagNameNS(DAV, 'prop')[0] ?? response,
		}))
		.filter(({ href }) => href !== ownPath)
}

function text(prop: Element, namespace: string, name: string): string {
	return prop.getElementsByTagNameNS(namespace, name)[0]?.textContent ?? ''
}

/** The user's own albums, by name. */
export async function listAlbums(): Promise<Album[]> {
	const entries = await propfind(albumsUrl(), '<nc:nbItems/>')
	return entries
		.map(({ href, prop }) => ({
			name: href.replace(/\/$/, '').split('/').at(-1) ?? '',
			count: Number(text(prop, NEXTCLOUD, 'nbItems')) || 0,
		}))
		.sort((a, b) => a.name.localeCompare(b.name))
}

/** The ids of the files in the album. */
export async function albumFileIds(name: string): Promise<number[]> {
	const entries = await propfind(`${albumsUrl()}${encodeURIComponent(name)}/`, '<oc:fileid/>')
	return entries.map(({ prop }) => Number(text(prop, OWNCLOUD, 'fileid'))).filter((id) => id > 0)
}

/** Creates an empty Nextcloud Photos album via WebDAV MKCOL (ignores 405 if it already exists). */
export async function createAlbum(name: string): Promise<void> {
	const trimmed = name.trim()
	if (trimmed === '') {
		throw new Error('Album name cannot be empty')
	}
	try {
		await axios.request({
			method: 'MKCOL',
			url: `${albumsUrl()}${encodeURIComponent(trimmed)}`,
		})
	} catch (error) {
		if (isAxiosError(error) && error.response?.status === 405) {
			return
		}
		throw error
	}
}

/**
 * Adds a Nextcloud Files image to a Photos album via WebDAV COPY (zero-copy reference).
 * Returns `'exists'` when Photos responds 409 Conflict (already in the album).
 */
export async function addFileToAlbum(albumName: string, relativePath: string): Promise<'added' | 'exists'> {
	const fileName = relativePath.split('/').at(-1) ?? 'photo.jpg'
	const destination = new URL(
		`${albumsUrl()}${encodeURIComponent(albumName)}/${encodeURIComponent(fileName)}`,
		window.location.origin,
	).href
	try {
		await axios.request({
			method: 'COPY',
			url: filesUrl(relativePath),
			headers: { Destination: destination },
		})
		return 'added'
	} catch (error) {
		if (isAxiosError(error) && error.response?.status === 409) {
			return 'exists'
		}
		throw error
	}
}

/**
 * Adds local trip files not yet confirmed in the given Nextcloud Photos album without duplicating.
 * Files already confirmed in this album (`file.synced === true`) that are now absent from the album
 * were removed by the user and are intentionally NOT re-added.
 */
export async function syncFilesToAlbum(albumName: string, files: TripPhotoFile[]): Promise<{ added: number, failed: number, confirmedFileIds: number[] }> {
	if (files.length === 0) {
		return { added: 0, failed: 0, confirmedFileIds: [] }
	}
	const existing = new Set(await albumFileIds(albumName))
	const confirmedFileIds: number[] = []
	let added = 0
	let failed = 0
	for (const file of files) {
		if (existing.has(file.fileId)) {
			if (!file.synced) {
				confirmedFileIds.push(file.fileId)
			}
			continue
		}
		if (file.synced) {
			continue
		}
		try {
			const status = await addFileToAlbum(albumName, file.path)
			if (status === 'added') {
				added++
			}
			existing.add(file.fileId)
			confirmedFileIds.push(file.fileId)
		} catch {
			failed++
		}
	}
	return { added, failed, confirmedFileIds }
}
