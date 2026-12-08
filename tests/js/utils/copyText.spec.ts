/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { afterEach, describe, expect, it, vi } from 'vitest'
import { copyToClipboard } from '../../../src/utils/copyText.ts'

describe('copyToClipboard', () => {
	afterEach(() => {
		vi.restoreAllMocks()
	})

	it('uses navigator.clipboard in secure contexts', async () => {
		vi.stubGlobal('isSecureContext', true)
		const writeText = vi.fn().mockResolvedValue(undefined)
		Object.defineProperty(navigator, 'clipboard', { value: { writeText }, configurable: true })

		expect(await copyToClipboard('https://cloud.example/s/abc')).toBe(true)
		expect(writeText).toHaveBeenCalledWith('https://cloud.example/s/abc')
	})

	it('falls back to selecting the provided input on plain HTTP origins', async () => {
		vi.stubGlobal('isSecureContext', false)
		const input = document.createElement('input')
		input.value = 'http://192.0.2.10/s/abc'
		document.body.append(input)
		const execCommand = vi.fn().mockReturnValue(true)
		document.execCommand = execCommand

		expect(await copyToClipboard(input.value, input)).toBe(true)
		expect(document.activeElement).toBe(input)
		expect(execCommand).toHaveBeenCalledWith('copy')

		execCommand.mockReturnValue(false)
		expect(await copyToClipboard(input.value, input)).toBe(false)
		input.remove()
	})
})
