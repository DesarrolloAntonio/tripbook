/*!
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import axios from '@nextcloud/axios'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { addFileToAlbum, albumFileIds, createAlbum, listAlbums, syncFilesToAlbum } from '../../../src/api/albums.ts'

vi.mock('@nextcloud/axios', () => ({
	default: { request: vi.fn() },
	isAxiosError: (err: unknown) => typeof err === 'object' && err !== null && 'isAxiosError' in err,
}))
const user = vi.hoisted(() => ({ uid: 'alice' }))

vi.mock('@nextcloud/auth', () => ({ getCurrentUser: () => user }))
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
		user.uid = 'alice'
	})

	it('leaves out the albums collection itself for a user id the server does not encode', async () => {
		user.uid = 'alice@example.com'
		request.mockResolvedValue(multistatus(
			response('/remote.php/dav/photos/alice@example.com/albums/', ''),
			response('/remote.php/dav/photos/alice@example.com/albums/Alps/', '<nc:nbItems>3</nc:nbItems>'),
		))

		expect(await listAlbums()).toEqual([{ name: 'Alps', count: 3 }])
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

	it('creates an album via WebDAV MKCOL and treats 405 as idempotent', async () => {
		request.mockResolvedValueOnce({ data: '' })
		await createAlbum('Alps 2026')
		expect(request).toHaveBeenCalledWith({
			method: 'MKCOL',
			url: 'https://cloud.example/remote.php/dav/photos/alice/albums/Alps%202026',
		})

		request.mockRejectedValueOnce({ isAxiosError: true, response: { status: 405 } })
		await expect(createAlbum('Alps 2026')).resolves.toBeUndefined()
		await expect(createAlbum('   ')).rejects.toThrow()
	})

	it('adds a file via WebDAV COPY (treating 409 as exists) and syncs missing files only', async () => {
		request.mockResolvedValueOnce({ data: '' })
		expect(await addFileToAlbum('Alps', 'Tripbook/trips/t1/dish.jpg')).toBe('added')
		expect(request).toHaveBeenCalledWith({
			method: 'COPY',
			url: 'https://cloud.example/remote.php/dav/files/alice/Tripbook/trips/t1/dish.jpg',
			headers: { Destination: 'https://cloud.example/remote.php/dav/photos/alice/albums/Alps/dish.jpg' },
		})

		request.mockRejectedValueOnce({ isAxiosError: true, response: { status: 409 } })
		expect(await addFileToAlbum('Alps', 'Tripbook/trips/t1/dish.jpg')).toBe('exists')

		// syncFilesToAlbum skips fileId 101 (already present -> confirmed), skips fileId 104
		// (previously synced and removed from album -> NOT re-added!), copies 102, counts failure on 103.
		request.mockResolvedValueOnce(multistatus(
			response('/remote.php/dav/photos/alice/albums/Alps/', ''),
			response('/remote.php/dav/photos/alice/albums/Alps/101-a.jpg', '<oc:fileid>101</oc:fileid>'),
		))
		request.mockResolvedValueOnce({ data: '' })
		request.mockRejectedValueOnce(new Error('network'))

		const summary = await syncFilesToAlbum('Alps', [
			{ photoId: 'p1', fileId: 101, path: 'a.jpg', synced: false },
			{ photoId: 'p2', fileId: 102, path: 'b.jpg', synced: false },
			{ photoId: 'p3', fileId: 103, path: 'c.jpg', synced: false },
			{ photoId: 'p4', fileId: 104, path: 'removed.jpg', synced: true },
		])
		expect(summary).toEqual({ added: 1, failed: 1, confirmedFileIds: [101, 102] })
	})
})
