/*!
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { ErrorBody } from './types.ts'

import axios, { isAxiosError } from '@nextcloud/axios'
import { generateOcsUrl } from '@nextcloud/router'

const API_BASE = '/apps/tripbook/api/v1'

export const NOT_FOUND = 404

const CONFLICT = 409

const PRECONDITION_FAILED = 412

/** Statuses whose body is the current entity instead of an error (see docs/sync-protocol.md). */
const ENTITY_ERROR_STATUSES = [CONFLICT, PRECONDITION_FAILED]

export type HttpMethod = 'GET' | 'POST' | 'PUT' | 'DELETE'

export type QueryParams = Record<string, string | number | string[] | undefined>

export interface OcsOptions {
	params?: QueryParams
	body?: unknown
	/** The version the write is based on; sent as `If-Match`. */
	ifMatch?: number
	/** The type of a raw (non-JSON) body such as a file. */
	contentType?: string
	/** Called while a body is sent, with the sent share between 0 and 1. */
	onUploadProgress?: (fraction: number) => void
}

export interface OcsResponse<T> {
	data: T
	/** The entity version from the `ETag` header, without quotes. */
	etag?: string
	/** Response headers, lowercase names. */
	headers: Record<string, string>
}

interface OcsEnvelope<T> {
	ocs: {
		meta: { message?: string }
		data: T
	}
}

/** A failed API request. `status` is 0 when no response arrived. */
export class ApiError extends Error {
	readonly status: number
	readonly reason?: string
	/** The current entity, for 409 and 412. */
	readonly server?: unknown
	/** What failed, by field name (e.g. invalid fields of a 400). */
	readonly errors?: Record<string, string>

	constructor(status: number, reason?: string, server?: unknown, errors?: Record<string, string>) {
		super(reason ?? `Request failed with status ${status}`)
		this.name = 'ApiError'
		this.status = status
		this.reason = reason
		this.server = server
		this.errors = errors
	}
}

/** The server's current version of entity `id` when `error` is a 412 for it, else undefined. */
export function conflictingEntity<T extends { id: string }>(error: unknown, id: string): T | undefined {
	if (!(error instanceof ApiError) || error.status !== PRECONDITION_FAILED) {
		return undefined
	}
	const server = error.server
	const isThatEntity = typeof server === 'object' && server !== null && 'id' in server && server.id === id
	// The 412 body is the entity of the request's type (docs/sync-protocol.md), checked here by id.
	return isThatEntity ? server as T : undefined
}

/** Tagged template for API paths that URL-encodes the interpolated ids: path`/places/${id}`. */
export function path(segments: TemplateStringsArray, ...ids: string[]): string {
	return segments.reduce((result, segment, index) => result + encodeURIComponent(ids[index - 1] ?? '') + segment)
}

/** Absolute URL of an API endpoint given relative to `/api/v1`. */
export function apiUrl(endpoint: string): string {
	return generateOcsUrl(API_BASE + endpoint)
}

/** Calls the Tripbook OCS API at `endpoint` (relative to `/api/v1`) and unwraps the envelope. */
export async function ocs<T>(method: HttpMethod, endpoint: string, options: OcsOptions = {}): Promise<OcsResponse<T>> {
	try {
		const response = await axios.request<OcsEnvelope<T>>({
			method,
			url: apiUrl(endpoint),
			params: definedParams(options.params),
			data: options.body,
			headers: requestHeaders(options),
			onUploadProgress: options.onUploadProgress && ((event) => options.onUploadProgress?.(event.progress ?? 0)),
		})
		const headers = lowercaseHeaders(response.headers)
		return { data: response.data.ocs.data, etag: parseEtag(headers.etag), headers }
	} catch (error) {
		throw toApiError(error)
	}
}

/** Like {@link ocs}, for callers that only need the payload. */
export async function ocsData<T>(method: HttpMethod, endpoint: string, options: OcsOptions = {}): Promise<T> {
	return (await ocs<T>(method, endpoint, options)).data
}

function requestHeaders({ ifMatch, contentType }: OcsOptions): Record<string, string> {
	const headers: Record<string, string> = { 'OCS-APIRequest': 'true', Accept: 'application/json' }
	if (ifMatch !== undefined) {
		headers['If-Match'] = `"${ifMatch}"`
	}
	if (contentType !== undefined) {
		headers['Content-Type'] = contentType
	}
	return headers
}

function definedParams(params: QueryParams | undefined): Record<string, string | number | string[]> | undefined {
	if (params === undefined) {
		return undefined
	}
	return Object.fromEntries(
		Object.entries(params).filter((entry): entry is [string, string | number | string[]] => {
			const value = entry[1]
			return value !== undefined && (!Array.isArray(value) || value.length > 0)
		}),
	)
}

function lowercaseHeaders(headers: object): Record<string, string> {
	return Object.fromEntries(Object.entries(headers).map(([name, value]) => [name.toLowerCase(), String(value)]))
}

function parseEtag(etag: string | undefined): string | undefined {
	return etag?.replace(/^"|"$/g, '')
}

function toApiError(error: unknown): ApiError {
	if (!isAxiosError<OcsEnvelope<unknown>>(error)) {
		return new ApiError(0, error instanceof Error ? error.message : String(error))
	}
	if (error.response === undefined) {
		return new ApiError(0, error.message)
	}
	const { status, data } = error.response
	const body = data?.ocs?.data
	// An empty OCS message is no reason.
	const ocsMessage = data?.ocs?.meta.message || undefined
	// By shape first: a 409 or 412 that explains why (e.g. "disabled") carries no entity.
	if (isErrorBody(body)) {
		return new ApiError(status, body.message, undefined, body.errors)
	}
	if (ENTITY_ERROR_STATUSES.includes(status)) {
		return new ApiError(status, ocsMessage, body)
	}
	return new ApiError(status, ocsMessage ?? error.message)
}

function isErrorBody(body: unknown): body is ErrorBody {
	return typeof body === 'object' && body !== null && 'message' in body && 'errors' in body
}
