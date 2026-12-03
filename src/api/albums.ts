/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { getCurrentUser } from '@nextcloud/auth'
import axios from '@nextcloud/axios'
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
	const ownPath = decodeURIComponent(new URL(url).pathname)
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
