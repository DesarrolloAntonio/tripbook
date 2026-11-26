/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Deleted, Membership } from './types.ts'

import { ocsData, path } from './http.ts'
import { fetchAllPages } from './paging.ts'

export interface MembershipFilter {
	placeId?: string
	collectionId?: string
}

export function listMemberships(filter: MembershipFilter): Promise<Membership[]> {
	return fetchAllPages((limit, offset) => ocsData<Membership[]>('GET', '/memberships', { params: { ...filter, limit, offset } }))
}

export function createMembership(placeId: string, collectionId: string): Promise<Membership> {
	return ocsData('POST', '/memberships', { body: { placeId, collectionId } })
}

export function deleteMembership(id: string): Promise<Deleted> {
	return ocsData('DELETE', path`/memberships/${id}`)
}
