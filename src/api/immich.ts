/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { ImmichAlbum, ImmichStatus } from './types.ts'

import { ocsData } from './http.ts'

export function getImmichStatus(): Promise<ImmichStatus> {
	return ocsData('GET', '/immich/status')
}

export function saveImmichCredentials(apiKey: string): Promise<ImmichStatus> {
	return ocsData('PUT', '/immich/credentials', { body: { apiKey } })
}

export function deleteImmichCredentials(): Promise<ImmichStatus> {
	return ocsData('DELETE', '/immich/credentials')
}

export function listImmichAlbums(): Promise<ImmichAlbum[]> {
	return ocsData('GET', '/immich/albums')
}
