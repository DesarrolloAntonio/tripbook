/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Ref } from 'vue'
import type { Place } from '../api/types.ts'
import type { PlaceDraft } from '../models/placeDraft.ts'

import { t } from '@nextcloud/l10n'
import { shallowRef } from 'vue'
import { conflictingEntity } from '../api/http.ts'
import { changedFields, draftOf, emptyDraft } from '../models/placeDraft.ts'
import { reportError } from '../reportError.ts'
import { usePlacesStore } from '../stores/places.ts'

/**
 * What an edit of `draft` is based on (the server place last taken, and its version for
 * If-Match), and the "changed elsewhere" choice after a 412. Taking a newer server place keeps
 * only the fields the user changed, so other changes made meanwhile are never reverted.
 */
export function usePlaceConflict(draft: Ref<PlaceDraft>) {
	const places = usePlacesStore()
	/** The server's place after a 412, until the user reloads it or overwrites it. */
	const conflict = shallowRef<Place | null>(null)
	let baseDraft = emptyDraft()
	let baseVersion = 0

	/** Edits `place` from scratch. */
	function adopt(place: Place): void {
		baseDraft = draftOf(place)
		baseVersion = place.version
		draft.value = draftOf(place)
	}

	/** Bases the edit on `latest`, keeping the user's changes on top of it. */
	function rebase(latest: Place): void {
		const changes = changedFields(draft.value, baseDraft)
		adopt(latest)
		draft.value = { ...draft.value, ...changes }
	}

	/** Rebases the edit of place `placeId` (none for a new place) on the server's current place. */
	async function catchUp(placeId: string | null): Promise<void> {
		if (placeId === null) {
			return
		}
		try {
			await places.refresh(placeId)
		} catch (error) {
			reportError(t('tripbook', 'Could not load the place'), error)
			return
		}
		const latest = places.byId[placeId]
		if (latest !== undefined) {
			rebase(latest)
		}
	}

	/** Whether `error` is a 412 for place `placeId`; if so the choice is offered. */
	function detect(error: unknown, placeId: string | null): boolean {
		const latest = placeId === null ? undefined : conflictingEntity<Place>(error, placeId)
		conflict.value = latest ?? null
		return latest !== undefined
	}

	/** Drops the user's changes for the server's place; returns it, or null without a conflict. */
	function reload(): Place | null {
		const latest = conflict.value
		conflict.value = null
		if (latest !== null) {
			adopt(latest)
		}
		return latest
	}

	/** Puts the user's changes on the server's place; false without a conflict. */
	function overwrite(): boolean {
		const latest = conflict.value
		conflict.value = null
		if (latest !== null) {
			rebase(latest)
		}
		return latest !== null
	}

	/** Whether the draft differs from the place the edit is based on. */
	function hasChanges(): boolean {
		return Object.keys(changedFields(draft.value, baseDraft)).length > 0
	}

	return { conflict, version: () => baseVersion, hasChanges, adopt, catchUp, detect, reload, overwrite }
}
