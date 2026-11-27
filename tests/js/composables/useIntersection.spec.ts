/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h, nextTick, ref } from 'vue'
import { useIntersection } from '../../../src/composables/useIntersection.ts'

type Report = (entries: Array<{ isIntersecting: boolean }>) => void

/** Reports every observed element as visible right away, like a sentinel that stays on screen. */
class VisibleObserver {
	private readonly report: Report

	constructor(report: Report) {
		this.report = report
	}

	observe(): void {
		this.report([{ isIntersecting: true }])
	}

	disconnect(): void {}
}

describe('useIntersection', () => {
	beforeEach(() => {
		vi.stubGlobal('IntersectionObserver', VisibleObserver)
	})

	afterEach(() => {
		vi.unstubAllGlobals()
	})

	it('checks a target that stays visible again when the recheck source changes', async () => {
		const onVisible = vi.fn()
		const pages = ref(1)
		mount(defineComponent({
			setup() {
				const target = ref<HTMLElement | null>(null)
				useIntersection(target, onVisible, () => pages.value)
				return () => h('div', { ref: target })
			},
		}))
		await nextTick()
		expect(onVisible).toHaveBeenCalledTimes(1)

		pages.value = 2
		await nextTick()

		expect(onVisible).toHaveBeenCalledTimes(2)
	})
})
