/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { flushPromises } from '@vue/test-utils'
import { vi } from 'vitest'

/*
 * Menus, popovers and select lists of @nextcloud/vue are rendered into the body, on the next
 * frames rather than on the next tick: on a slow machine (CI) they are not there yet after
 * `flushPromises`. These wait for them.
 */

/** The element matching `selector` in the body once it has appeared. */
export async function bodyElement<T extends HTMLElement = HTMLElement>(selector: string): Promise<T> {
	return vi.waitFor(() => {
		const element = document.body.querySelector<T>(selector)
		if (element === null) {
			throw new Error(`${selector} has not appeared`)
		}
		return element
	})
}

/** Clicks the element with `role` whose text is `label`, once it has appeared in the body. */
export async function clickInBody(role: 'menuitem' | 'option', label: string): Promise<void> {
	const item = await vi.waitFor(() => {
		const found = Array.from(document.body.querySelectorAll<HTMLElement>(`[role="${role}"]`))
			.find((element) => element.textContent?.trim() === label)
		if (found === undefined) {
			throw new Error(`no ${role} "${label}" has appeared`)
		}
		return found
	})
	item.click()
	await flushPromises()
}
