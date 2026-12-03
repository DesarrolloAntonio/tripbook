/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import axios from '@nextcloud/axios'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { albumFileIds, listAlbums } from '../../../src/api/albums.ts'

vi.mock('@nextcloud/axios', () => ({ default: { request: vi.fn() } }))
vi.mock('@nextcloud/auth', () => ({ getCurrentUser: () => ({ uid: 'alice' }) }))
vi.mock('@nextcloud/router', () => ({ generateRemoteUrl: (service: string) => `https://cloud.example/remote.php/${service}` }))

const request = vi.mocked(axios.request)

function multistatus(...responses: string[]): { data: string } {
	return { data: `<?xml version="1.0"?><d:multistatus xmlns:d="DAV:" xmlns:oc="http://owncloud.org/ns" xmlns:nc="http://nextcloud.org/ns">${responses.join('')}</d:multistatus>` }
}

function response(href: string, props: string): string {
	return `<d:response><d:href>${href}</d:href><d:propstat><d:prop>${props}</d:prop><d:status>HTTP/1.1 200 OK</d:status></d:propstat></d:response>`
}

describe('albums', () => {
	beforeEach(() => {
		request.mockReset()
	})

	it('lists the albums of the user with their number of photos, by name', async () => {
		request.mockResolvedValue(multistatus(
			response('/remote.php/dav/photos/alice/albums/', ''),
			response('/remote.php/dav/photos/alice/albums/Summer%20in%20Iceland/', '<nc:nbItems>12</nc:nbItems>'),
			response('/remote.php/dav/photos/alice/albums/Alps/', '<nc:nbItems>3</nc:nbItems>'),
		))

		const albums = await listAlbums()

		expect(request).toHaveBeenCalledWith(expect.objectContaining({
			method: 'PROPFIND',
			url: 'https://cloud.example/remote.php/dav/photos/alice/albums/',
			headers: expect.objectContaining({ Depth: '1' }),
		}))
		expect(albums).toEqual([{ name: 'Alps', count: 3 }, { name: 'Summer in Iceland', count: 12 }])
	})

	it('gives the file ids of an album', async () => {
		request.mockResolvedValue(multistatus(
			response('/remote.php/dav/photos/alice/albums/Alps/', ''),
			response('/remote.php/dav/photos/alice/albums/Alps/101-a.jpg', '<oc:fileid>101</oc:fileid>'),
			response('/remote.php/dav/photos/alice/albums/Alps/102-b.jpg', '<oc:fileid>102</oc:fileid>'),
		))

		const ids = await albumFileIds('Alps & more')

		expect(request).toHaveBeenCalledWith(expect.objectContaining({
			method: 'PROPFIND',
			url: 'https://cloud.example/remote.php/dav/photos/alice/albums/Alps%20%26%20more/',
		}))
		expect(ids).toEqual([101, 102])
	})
})
