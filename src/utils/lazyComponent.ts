/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { AsyncComponentLoader, Component } from 'vue'

import { defineAsyncComponent } from 'vue'
import { reportError } from '../reportError.ts'

/** A component loaded on first use; a failed load tells the user `failureMessage` (translated). */
export function lazyComponent<T extends Component>(loader: AsyncComponentLoader<T>, failureMessage: string): T {
	return defineAsyncComponent<T>({
		loader,
		onError: (error, _retry, fail) => {
			reportError(failureMessage, error)
			fail()
		},
	})
}
