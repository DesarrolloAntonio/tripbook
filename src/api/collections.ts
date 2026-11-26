/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Collection, CollectionFields, Deleted } from './types.ts'

import { ocsData, path } from './http.ts'
import { fetchAllPages } from './paging.ts'

export function listCollections(): Promise<Collection[]> {
	return fetchAllPages((limit, offset) => ocsData<Collection[]>('GET', '/collections', { params: { limit, offset } }))
}

export function createCollection(fields: CollectionFields): Promise<Collection> {
	return ocsData('POST', '/collections', { body: fields })
}

/** Changes only the given fields; `version` is the one the edit is based on (412 if they changed since). */
export function updateCollection(id: string, fields: Partial<CollectionFields>, version: number): Promise<Collection> {
	return ocsData('PUT', path`/collections/${id}`, { body: fields, ifMatch: version })
}

/** Deletes the collection and its memberships; the places stay. */
export function deleteCollection(id: string): Promise<Deleted> {
	return ocsData('DELETE', path`/collections/${id}`)
}
