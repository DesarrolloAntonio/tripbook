/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Category, CategoryFields, Deleted } from './types.ts'

import { ocsData, path } from './http.ts'
import { fetchAllPages } from './paging.ts'

export function listCategories(): Promise<Category[]> {
	return fetchAllPages((limit, offset) => ocsData<Category[]>('GET', '/categories', { params: { limit, offset } }))
}

/** Creates a category; without icon or color the server gives the first of each list. */
export function createCategory(fields: Pick<CategoryFields, 'name'> & Partial<CategoryFields>): Promise<Category> {
	return ocsData('POST', '/categories', { body: fields })
}

/** Changes only the given fields; `version` is the one the edit is based on (412 if they changed since). */
export function updateCategory(id: string, fields: Partial<CategoryFields>, version: number): Promise<Category> {
	return ocsData('PUT', path`/categories/${id}`, { body: fields, ifMatch: version })
}

/** Deletes the category; the server moves its places to the general category. */
export function deleteCategory(id: string): Promise<Deleted> {
	return ocsData('DELETE', path`/categories/${id}`)
}
