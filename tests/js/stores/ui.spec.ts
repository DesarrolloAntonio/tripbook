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

	it('opens the new place form over the view it was asked from', () => {
		const ui = useUiStore()

		ui.followRoute({ name: RouteName.MapNewPlace, params: {} })

		expect(ui.placeForm).toEqual({ placeId: null })
		expect(ui.view).toBe('map')
		expect(ui.sidebarPlaceId).toBeNull()
	})

	it('opens the edit form of a place instead of its sidebar', () => {
		const ui = useUiStore()
		ui.followRoute({ name: RouteName.Place, params: { id: 'p1' } })

		ui.followRoute({ name: RouteName.EditPlace, params: { id: 'p1' } })

		expect(ui.placeForm).toEqual({ placeId: 'p1' })
		expect(ui.view).toBe('grid')
		expect(ui.sidebarPlaceId).toBeNull()
	})

	it('closes the form on any other route', () => {
		const ui = useUiStore()
		ui.followRoute({ name: RouteName.NewPlace, params: {} })

		ui.followRoute({ name: RouteName.Places, params: {} })

		expect(ui.placeForm).toBeNull()
	})

	it('opens the sidebar over a collection and remembers the collection', () => {
		const ui = useUiStore()

		ui.followRoute({ name: RouteName.CollectionPlace, params: { collectionId: 'c1', id: 'p1' } })

		expect(ui.sidebarPlaceId).toBe('p1')
		expect(ui.view).toBe('collection')
		expect(ui.collectionId).toBe('c1')
	})

	it('opens the new place form over a collection', () => {
		const ui = useUiStore()

		ui.followRoute({ name: RouteName.CollectionNewPlace, params: { collectionId: 'c1' } })

		expect(ui.placeForm).toEqual({ placeId: null })
		expect(ui.collectionId).toBe('c1')
	})

	it('forgets the collection on routes outside it', () => {
		const ui = useUiStore()
		ui.followRoute({ name: RouteName.Collection, params: { collectionId: 'c1' } })

		ui.followRoute({ name: RouteName.Places, params: {} })

		expect(ui.collectionId).toBeNull()
		expect(ui.view).toBe('grid')
	})
})
