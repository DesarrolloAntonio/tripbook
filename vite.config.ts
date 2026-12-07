/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { createAppConfig } from '@nextcloud/vite-config'
import { join, resolve } from 'node:path'

// Emits js/tripbook-main.mjs, the script templates/main.php loads, and js/tripbook-reference.mjs,
// which RenderReferenceListener loads wherever Nextcloud renders links.
export default createAppConfig(
	{
		main: resolve(join('src', 'main.ts')),
		public: resolve(join('src', 'public.ts')),
		reference: resolve(join('src', 'reference.ts')),
	},
	{
		createEmptyCSSEntryPoints: true,
	},
)
