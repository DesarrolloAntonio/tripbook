/*!
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { showSuccess } from '@nextcloud/dialogs'
import { useRoute, useRouter } from 'vue-router'
import { removeTag, renameTag } from '../api/tags.ts'
import { n, t } from '../l10n.ts'
import { sameTag } from '../models/tags.ts'
import { reportError } from '../reportError.ts'
import { usePlacesStore } from '../stores/places.ts'
import { useTagsStore } from '../stores/tags.ts'

/** Renaming (or merging) and removing a tag on every place, telling the user how it went. */
export function useTagEditing() {
	const places = usePlacesStore()
	const tags = useTagsStore()
	const route = useRoute()
	const router = useRouter()

	/** Renames the tag; to the name of another tag, merges them. A blank or unchanged name does nothing. */
	async function rename(tag: string, name: string): Promise<void> {
		const trimmed = name.trim()
		if (trimmed === '' || trimmed === tag) {
			return
		}
		let changed: number
		try {
			changed = await renameTag(tag, trimmed)
		} catch (error) {
			reportError(t('tripbook', 'Could not rename the tag'), error)
			return
		}
		showSuccess(n('tripbook', 'Tag renamed on %n place', 'Tag renamed on %n places', changed))
		await afterRewrite(tag, trimmed)
	}

	async function remove(tag: string): Promise<void> {
		let changed: number
		try {
			changed = await removeTag(tag)
		} catch (error) {
			reportError(t('tripbook', 'Could not remove the tag'), error)
			return
		}
		showSuccess(n('tripbook', 'Tag removed from %n place', 'Tag removed from %n places', changed))
		await afterRewrite(tag, undefined)
	}

	/** A filter by the old tag follows it to its new name, or stops when it is gone. */
	async function afterRewrite(tag: string, name: string | undefined): Promise<void> {
		const raw = route.query.tag
		const current = typeof raw === 'string'
			? [raw]
			: (Array.isArray(raw) ? raw.filter((entry): entry is string => typeof entry === 'string') : [])
		if (current.some((candidate) => sameTag(candidate, tag))) {
			const updated: string[] = []
			for (const candidate of current) {
				const next = sameTag(candidate, tag) ? name : candidate
				if (next !== undefined && !updated.some((existing) => sameTag(existing, next))) {
					updated.push(next)
				}
			}
			const nextParam = updated.length === 0 ? undefined : (updated.length === 1 ? updated[0] : updated)
			await router.push({ query: { ...route.query, tag: nextParam } })
		}
		await Promise.all([tags.reload(), places.reloadAfterTagRewrite(tag)])
	}

	return { rename, remove }
}
