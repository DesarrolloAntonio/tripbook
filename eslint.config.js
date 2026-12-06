/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { recommended } from '@nextcloud/eslint-config'

export default [
	...recommended,
	{
		rules: {
			// Types and intention-revealing names document the code; JSDoc only where it adds a why.
			'jsdoc/require-jsdoc': 'off',
			'jsdoc/require-param': 'off',
			'jsdoc/require-returns': 'off',
		},
	},
	{
		files: ['src/**'],
		ignores: ['src/l10n.ts'],
		rules: {
			// Its translations are HTML; the app renders text. See src/l10n.ts.
			'no-restricted-imports': ['error', {
				paths: [{
					name: '@nextcloud/l10n',
					importNames: ['t', 'n', 'translate', 'translatePlural'],
					message: 'Import t and n from src/l10n.ts, which returns plain text.',
				}],
			}],
		},
	},
]
