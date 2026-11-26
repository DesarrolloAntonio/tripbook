/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it } from 'vitest'
import { RouteName } from '../../../src/routeNames.ts'
import { useUiStore } from '../../../src/stores/ui.ts'

describe('ui store', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
	})

	it('opens the sidebar on a place route', () => {
		const ui = useUiStore()

		ui.followRoute({ name: RouteName.Place, params: { id: 'p1' } })

		expect(ui.sidebarPlaceId).toBe('p1')
		expect(ui.view).toBe('grid')
	})

	it('shows the map and closes the sidebar on the map route', () => {
		const ui = useUiStore()
		ui.followRoute({ name: RouteName.Place, params: { id: 'p1' } })

		ui.followRoute({ name: RouteName.Map, params: {} })

		expect(ui.sidebarPlaceId).toBeNull()
		expect(ui.view).toBe('map')
	})

	it('opens the sidebar over the map on the map place route', () => {
		const ui = useUiStore()

		ui.followRoute({ name: RouteName.MapPlace, params: { id: 'p1' } })

		expect(ui.sidebarPlaceId).toBe('p1')
		expect(ui.view).toBe('map')
	})
})
