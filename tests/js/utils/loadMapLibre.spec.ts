/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type * as MapLibre from 'maplibre-gl'

import { describe, expect, it, vi } from 'vitest'
import { ignoreMissingStyleImages } from '../../../src/utils/loadMapLibre.ts'

describe('ignoreMissingStyleImages', () => {
	it('registers a missing style image resolver and adds a 1x1 transparent placeholder', () => {
		const images = new Set<string>()
		let resolver: ((id: string) => void | Promise<void>) | null = null
		const listeners = new Map<string, (event: { id: string }) => void>()
		const addImage = vi.fn((id: string) => {
			images.add(id)
		})
		const map = {
			hasImage: (id: string) => images.has(id),
			addImage,
			setMissingStyleImageResolver: vi.fn((cb: (id: string) => void | Promise<void>) => {
				resolver = cb
				return map
			}),
			on: vi.fn((event: string, cb: (event: { id: string }) => void) => {
				listeners.set(event, cb)
			}),
		} as unknown as MapLibre.Map

		ignoreMissingStyleImages(map)

		expect(resolver).not.toBeNull()
		resolver!('swimming_pool')
		resolver!('swimming_pool')
		expect(addImage).toHaveBeenCalledTimes(1)
		expect(addImage).toHaveBeenCalledWith('swimming_pool', { width: 1, height: 1, data: new Uint8Array(4) })

		listeners.get('styleimagemissing')?.({ id: 'atm' })
		expect(addImage).toHaveBeenCalledTimes(2)
		expect(addImage).toHaveBeenLastCalledWith('atm', { width: 1, height: 1, data: new Uint8Array(4) })
	})
})
