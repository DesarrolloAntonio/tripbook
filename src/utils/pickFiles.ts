/*!
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { FilePickerClosed, getFilePickerBuilder } from '@nextcloud/dialogs'
import { t } from '../l10n.ts'

export interface PickedFile {
	id: number
	name: string
	path: string
	mime: string | null
}

/** Asks the user to choose one or more files from Nextcloud Files (zero-copy attachment). */
export async function pickFiles(title: string): Promise<PickedFile[]> {
	const picker = getFilePickerBuilder(title)
		.setMultiSelect(true)
		.addButton({ label: t('tripbook', 'Attach'), variant: 'primary', callback: () => {} })
		.build()
	try {
		const nodes = await picker.pickNodes()
		return nodes.flatMap((node) => (node.fileid === undefined
			? []
			: [{
					id: node.fileid,
					name: node.basename || node.path.split('/').pop() || String(node.fileid),
					path: node.path,
					mime: node.mime ?? null,
				}]))
	} catch (error) {
		if (error instanceof FilePickerClosed) {
			return []
		}
		throw error
	}
}
