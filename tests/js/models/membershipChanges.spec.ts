/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Membership } from '../../../src/api/types.ts'

import { describe, expect, it } from 'vitest'
import { membershipChanges } from '../../../src/models/membershipChanges.ts'

function aMembership(id: string, collectionId: string): Membership {
	return { id, version: 1, deleted: false, createdAt: '', updatedAt: '', placeId: 'place-1', collectionId }
}

describe('membershipChanges', () => {
	it('joins the newly selected collections and leaves the deselected ones', () => {
		const current = [aMembership('m1', 'capitals'), aMembership('m2', 'museums')]

		const changes = membershipChanges(current, ['museums', 'towers'])

		expect(changes.join).toEqual(['towers'])
		expect(changes.leave).toEqual([current[0]])
	})

	it('changes nothing when the selection is the same', () => {
		expect(membershipChanges([aMembership('m1', 'capitals')], ['capitals'])).toEqual({ join: [], leave: [] })
	})
})
