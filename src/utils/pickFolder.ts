/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { FilePickerClosed, getFilePickerBuilder } from '@nextcloud/dialogs'
import { t } from '@nextcloud/l10n'

export interface PickedFolder {
	id: number
	/** Path in the user's Files, to show which folder was chosen. */
	path: string
}

const FOLDER_MIME = 'httpd/unix-directory'

/** Asks for a folder of the user's Files; null when the picker is closed without one. */
export async function pickFolder(title: string): Promise<PickedFolder | null> {
	const picker = getFilePickerBuilder(title)
		.setMultiSelect(false)
		.allowDirectories()
		.setMimeTypeFilter([FOLDER_MIME])
		.addButton({ label: t('tripbook', 'Choose'), variant: 'primary', callback: () => {} })
		.build()
	try {
		const [folder] = await picker.pickNodes()
		return folder?.fileid === undefined ? null : { id: folder.fileid, path: folder.path }
	} catch (error) {
		if (error instanceof FilePickerClosed) {
			return null
		}
		throw error
	}
}
