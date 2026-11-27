/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type * as NextcloudAxios from '@nextcloud/axios'

import axios from '@nextcloud/axios'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { ApiError, ocs } from '../../../src/api/http.ts'
import { aPlace } from '../fixtures.ts'

vi.mock('@nextcloud/axios', async (importOriginal) => ({
	...await importOriginal<typeof NextcloudAxios>(),
	default: { request: vi.fn() },
}))

const request = vi.mocked(axios.request)

function ocsResponse(data: unknown, status = 200, headers: Record<string, string> = {}) {
	return { status, headers, data: { ocs: { meta: { status: 'ok', statuscode: status, message: 'OK' }, data } } }
}

function ocsFailure(data: unknown, status: number, message = '') {
	return {
		isAxiosError: true,
		message: `Request failed with status code ${status}`,
		response: { status, headers: {}, data: { ocs: { meta: { status: 'failure', statuscode: status, message }, data } } },
	}
}

describe('ocs', () => {
	beforeEach(() => {
		request.mockReset()
	})

	it('builds the OCS URL and sends the OCS headers', async () => {
		request.mockResolvedValue(ocsResponse([]))

		await ocs('GET', '/places', { params: { category: 'hotel', maxDriveSeconds: undefined } })

		expect(request).toHaveBeenCalledWith(expect.objectContaining({
			method: 'GET',
			url: expect.stringMatching(/\/ocs\/v2\.php\/apps\/tripbook\/api\/v1\/places$/),
			params: { category: 'hotel' },
			headers: expect.objectContaining({ 'OCS-APIRequest': 'true', Accept: 'application/json' }),
		}))
	})

	it('sends If-Match as a quoted version and the body as data', async () => {
		request.mockResolvedValue(ocsResponse(aPlace()))

		await ocs('PUT', '/places/p1', { body: { name: 'Lake' }, ifMatch: 3 })

		expect(request).toHaveBeenCalledWith(expect.objectContaining({
			data: { name: 'Lake' },
			headers: expect.objectContaining({ 'If-Match': '"3"' }),
		}))
	})

	it('unwraps the OCS envelope and parses the ETag', async () => {
		const place = aPlace({ version: 7 })
		request.mockResolvedValue(ocsResponse(place, 200, { etag: '"7"', 'x-tripbook-hidden-no-travel': '2' }))

		const response = await ocs('GET', '/places/p1')

		expect(response.data).toEqual(place)
		expect(response.etag).toBe('7')
		expect(response.headers['x-tripbook-hidden-no-travel']).toBe('2')
	})

	it('sends a raw body with its type and reports the upload progress', async () => {
		request.mockImplementation((config) => {
			config.onUploadProgress?.({ progress: 0.5 } as never)
			return Promise.resolve(ocsResponse({}))
		})
		const progress = vi.fn()
		const file = new File(['x'], 'a.png', { type: 'image/png' })

		await ocs('PUT', '/photos/p1/content', { body: file, contentType: 'image/png', onUploadProgress: progress })

		expect(request).toHaveBeenCalledWith(expect.objectContaining({
			data: file,
			headers: expect.objectContaining({ 'Content-Type': 'image/png' }),
		}))
		expect(progress).toHaveBeenCalledWith(0.5)
	})

	it('maps a 412 to an ApiError holding the current entity', async () => {
		const current = aPlace({ version: 9, name: 'Changed elsewhere' })
		request.mockRejectedValue(ocsFailure(current, 412))

		const error = await ocs('PUT', '/places/p1', { body: { name: 'Mine' }, ifMatch: 3 }).catch((e: unknown) => e)

		expect(error).toBeInstanceOf(ApiError)
		expect(error).toMatchObject({ status: 412, server: current })
	})

	it('maps a 400 to an ApiError with the message and field errors', async () => {
		request.mockRejectedValue(ocsFailure({ message: 'Invalid fields', errors: { name: 'must not be empty' } }, 400))

		const error = await ocs('POST', '/places', { body: { name: '' } }).catch((e: unknown) => e)

		expect(error).toMatchObject({ status: 400, reason: 'Invalid fields', errors: { name: 'must not be empty' } })
		expect(error).toHaveProperty('server', undefined)
	})

	it('keeps the field errors of a 409 that explains itself instead of holding an entity', async () => {
		request.mockRejectedValue(ocsFailure({ message: 'collection already used', errors: { collection: 'already used' } }, 409))

		const error = await ocs('POST', '/memberships').catch((e: unknown) => e)

		expect(error).toMatchObject({ status: 409, errors: { collection: 'already used' } })
		expect(error).toHaveProperty('server', undefined)
	})

	it('maps a failure without a response to an ApiError with status 0', async () => {
		request.mockRejectedValue({ isAxiosError: true, message: 'Network Error' })

		const error = await ocs('GET', '/stats').catch((e: unknown) => e)

		expect(error).toMatchObject({ status: 0, reason: 'Network Error' })
	})
})
