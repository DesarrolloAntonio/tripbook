/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { showSuccess } from '@nextcloud/dialogs'
import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import SettingsImmich from '../../../src/components/SettingsImmich.vue'
import { deleteImmichCredentials, getImmichStatus, saveImmichCredentials } from '../../../src/api/immich.ts'

vi.mock('@nextcloud/dialogs')
vi.mock('../../../src/api/immich.ts')

describe('SettingsImmich', () => {
	beforeEach(() => {
		vi.resetAllMocks()
	})

	it('connects an API key and then allows disconnecting', async () => {
		vi.mocked(getImmichStatus).mockResolvedValue({ configured: true, connected: false, publicUrl: null, serverVersion: null })
		vi.mocked(saveImmichCredentials).mockResolvedValue({ configured: true, connected: true, publicUrl: null, serverVersion: '3.4.2' })
		vi.mocked(deleteImmichCredentials).mockResolvedValue({ configured: true, connected: false, publicUrl: null, serverVersion: null })

		const wrapper = mount(SettingsImmich)
		await flushPromises()

		expect(wrapper.text()).toContain('album.read, asset.read and asset.view')
		const input = wrapper.get<HTMLInputElement>('input[type="password"]')
		await input.setValue('my-immich-key')
		await wrapper.get('form').trigger('submit')
		await flushPromises()

		expect(saveImmichCredentials).toHaveBeenCalledWith('my-immich-key')
		expect(showSuccess).toHaveBeenCalledWith('Connected to Immich')
		expect(wrapper.text()).toContain('Your Immich account is connected (Immich 3.4.2).')

		const disconnect = wrapper.findAll('button').find((button) => button.text().includes('Disconnect'))
		expect(disconnect).toBeDefined()
		await disconnect!.trigger('click')
		await flushPromises()

		expect(deleteImmichCredentials).toHaveBeenCalledTimes(1)
		expect(showSuccess).toHaveBeenCalledWith('Disconnected from Immich')
		expect(wrapper.text()).not.toContain('Your Immich account is connected')
		wrapper.unmount()
	})

	it('warns when the connected Immich server is older than 1.106', async () => {
		vi.mocked(getImmichStatus).mockResolvedValue({ configured: true, connected: true, publicUrl: null, serverVersion: '1.105.0' })

		const wrapper = mount(SettingsImmich)
		await flushPromises()

		expect(wrapper.text()).toContain('Your Immich account is connected (Immich 1.105.0).')
		expect(wrapper.text()).toContain('Immich 1.105.0 is older than 1.106')
		wrapper.unmount()
	})
})
