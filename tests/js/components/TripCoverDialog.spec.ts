/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { StopDay } from '../../../src/models/tripStops.ts'

import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import TripCoverDialog from '../../../src/components/TripCoverDialog.vue'
import { aStop, aTripPhoto } from '../fixtures.ts'

const days: StopDay[] = [
	{
		date: '2026-08-12',
		stops: [
			{
				stop: aStop({ id: 's1', name: 'Geysir', date: '2026-08-12' }),
				number: 1,
				photos: [
					aTripPhoto({ id: 'p1', stopId: 's1', takenAt: '2026-08-12T10:15:00' }),
					aTripPhoto({ id: 'p-hidden', stopId: 's1', takenAt: '2026-08-12T10:20:00', hidden: true }),
				],
				position: { lat: 64.31, lon: -20.3 },
			},
		],
		loose: [
			aTripPhoto({ id: 'p2', stopId: null, takenAt: null }),
		],
	},
	{
		date: '2026-08-13',
		stops: [
			{
				stop: aStop({ id: 's2', name: 'Vik', date: '2026-08-13' }),
				number: 2,
				photos: [
					aTripPhoto({ id: 'p3', stopId: 's2', takenAt: '2026-08-13T16:30:00' }),
				],
				position: { lat: 63.42, lon: -19.01 },
			},
		],
		loose: [],
	},
]

describe('TripCoverDialog', () => {
	beforeEach(() => {
		document.body.replaceChildren(Object.assign(document.createElement('div'), { id: 'content-vue' }))
	})

	it('groups visible photos by day with lazy 256px thumbnails, accessible labels and marks the current cover', async () => {
		const wrapper = mount(TripCoverDialog, {
			props: {
				open: true,
				days,
				firstDate: '2026-08-12',
				currentCoverId: null,
				effectiveCoverId: 'p1',
			},
			attachTo: '#content-vue',
		})
		await flushPromises()

		const headings = [...document.querySelectorAll('.trip-cover-dialog__day-heading')].map((el) => el.textContent?.trim())
		expect(headings).toEqual(['Day 1 · Wed, Aug 12', 'Day 2 · Thu, Aug 13'])

		const tiles = [...document.querySelectorAll<HTMLButtonElement>('.trip-cover-dialog__tile')]
		expect(tiles).toHaveLength(3)
		expect(tiles[0]!.getAttribute('aria-pressed')).toBe('true')
		expect(tiles[0]!.getAttribute('aria-label')).toContain('Geysir')
		expect(tiles[1]!.getAttribute('aria-pressed')).toBe('false')
		expect(tiles[1]!.getAttribute('aria-label')).toBe('Photo 2')
		expect(tiles[2]!.getAttribute('aria-label')).toContain('Vik')

		const img = tiles[0]!.querySelector('img')
		expect(img?.getAttribute('loading')).toBe('lazy')
		expect(img?.getAttribute('width')).toBe('256')
		expect(img?.getAttribute('height')).toBe('256')
		expect(img?.getAttribute('src')).toContain('x=256&y=256')

		// Automatic cover active: "Use automatic" button is hidden.
		const buttons = [...document.querySelectorAll('button')].map((b) => b.textContent?.trim())
		expect(buttons).not.toContain('Use automatic')

		tiles[2]!.click()
		expect(wrapper.emitted('select')).toEqual([['p3']])

		wrapper.unmount()
	})

	it('shows Use automatic when a manual cover is chosen and emits null on click', async () => {
		const wrapper = mount(TripCoverDialog, {
			props: {
				open: true,
				days,
				firstDate: '2026-08-12',
				currentCoverId: 'p3',
				effectiveCoverId: 'p3',
			},
			attachTo: '#content-vue',
		})
		await flushPromises()

		const autoBtn = [...document.querySelectorAll('button')].find((b) => b.textContent?.trim() === 'Use automatic')
		expect(autoBtn).toBeDefined()
		autoBtn!.click()
		expect(wrapper.emitted('select')).toEqual([[null]])

		wrapper.unmount()
	})

	it('closes when Escape is pressed', async () => {
		const wrapper = mount(TripCoverDialog, {
			props: {
				open: true,
				days,
				firstDate: '2026-08-12',
				currentCoverId: null,
				effectiveCoverId: 'p1',
			},
			attachTo: '#content-vue',
		})
		await flushPromises()

		window.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }))
		await flushPromises()
		expect(wrapper.emitted('update:open')).toEqual([[false]])

		wrapper.unmount()
	})

	it('focuses and scrolls the current cover after the modal focus trap activates, only scrolling when off-screen', async () => {
		const rect = (top: number, bottom: number): DOMRect => ({
			top,
			bottom,
			left: 0,
			right: 300,
			width: 300,
			height: bottom - top,
			x: 0,
			y: top,
			toJSON: () => ({}),
		})

		const trigger = document.createElement('button')
		trigger.textContent = 'Change cover'
		document.body.appendChild(trigger)
		trigger.focus()

		const order: string[] = []
		const scrollIntoView = vi.fn(() => {
			order.push('tile-scroll')
		})
		const originalScrollIntoView = Element.prototype.scrollIntoView
		Element.prototype.scrollIntoView = scrollIntoView
		const getRectSpy = vi.spyOn(HTMLElement.prototype, 'getBoundingClientRect').mockImplementation(function(this: HTMLElement) {
			if (this.classList.contains('trip-cover-dialog')) {
				return rect(208, 983)
			}
			if (this.classList.contains('trip-cover-dialog__tile--current')) {
				return rect(1749, 1861)
			}
			return rect(0, 0)
		})

		try {
			const offscreen = mount(TripCoverDialog, {
				props: {
					open: true,
					days,
					firstDate: '2026-08-12',
					currentCoverId: 'p3',
					effectiveCoverId: 'p3',
				},
				attachTo: '#content-vue',
			})
			await flushPromises()

			// Before the modal focus trap moves focus into the dialog, nothing has scrolled yet.
			expect(scrollIntoView).not.toHaveBeenCalled()
			expect(document.activeElement).toBe(trigger)

			const currentTile = document.querySelector<HTMLButtonElement>('.trip-cover-dialog__tile--current')!
			const autoBtn = [...document.querySelectorAll('button')].find((b) => b.textContent?.trim() === 'Use automatic')!
			const originalTileFocus = currentTile.focus.bind(currentTile)
			const tileFocusSpy = vi.spyOn(currentTile, 'focus').mockImplementation((options?: FocusOptions) => {
				order.push('tile-focus')
				originalTileFocus(options)
			})

			// Simulate NcModal's focus trap focusing the first tabbable control ("Use automatic").
			order.push('trap-focus')
			autoBtn.focus()
			await flushPromises()

			expect(order).toEqual(['trap-focus', 'tile-focus', 'tile-scroll'])
			expect(tileFocusSpy).toHaveBeenCalledWith({ preventScroll: true })
			expect(document.activeElement).toBe(currentTile)
			expect(scrollIntoView).toHaveBeenCalledTimes(1)
			expect(scrollIntoView).toHaveBeenCalledWith({ behavior: 'instant', block: 'center' })
			offscreen.unmount()

			// When the current cover is already visible, focus still moves to it without scrolling.
			scrollIntoView.mockClear()
			trigger.focus()
			getRectSpy.mockImplementation(function(this: HTMLElement) {
				if (this.classList.contains('trip-cover-dialog')) {
					return rect(208, 983)
				}
				if (this.classList.contains('trip-cover-dialog__tile--current')) {
					return rect(250, 362)
				}
				return rect(0, 0)
			})

			const onscreen = mount(TripCoverDialog, {
				props: {
					open: true,
					days,
					firstDate: '2026-08-12',
					currentCoverId: 'p1',
					effectiveCoverId: 'p1',
				},
				attachTo: '#content-vue',
			})
			await flushPromises()

			const onscreenAutoBtn = [...document.querySelectorAll('button')].find((b) => b.textContent?.trim() === 'Use automatic')!
			const onscreenTile = document.querySelector<HTMLButtonElement>('.trip-cover-dialog__tile--current')!
			onscreenAutoBtn.focus()
			await flushPromises()

			expect(document.activeElement).toBe(onscreenTile)
			expect(scrollIntoView).not.toHaveBeenCalled()
			onscreen.unmount()
		} finally {
			getRectSpy.mockRestore()
			Element.prototype.scrollIntoView = originalScrollIntoView
		}
	})
})
