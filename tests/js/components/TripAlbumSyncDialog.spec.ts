/*!
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import TripAlbumSyncDialog from '../../../src/components/TripAlbumSyncDialog.vue'
import { listAlbums } from '../../../src/api/albums.ts'
import { getImmichStatus, listImmichAlbums } from '../../../src/api/immich.ts'

vi.mock('../../../src/api/albums.ts')
vi.mock('../../../src/api/immich.ts')

function provideConfig(): void {
	const input = Object.assign(document.createElement('input'), { type: 'hidden', id: 'initial-state-tripbook-config' })
	input.value = btoa(JSON.stringify({ mapStyleUrl: '/style.json', photosEnabled: true, immichConfigured: true }))
	document.body.replaceChildren(input)
	Reflect.deleteProperty(window, '_nc_initial_state')
}

describe('TripAlbumSyncDialog', () => {
	beforeEach(() => {
		provideConfig()
		setActivePinia(createPinia())
		vi.resetAllMocks()
		vi.mocked(listAlbums).mockResolvedValue([{ name: 'Alps 2026', count: 12 }])
		vi.mocked(getImmichStatus).mockResolvedValue({ configured: true, connected: true, publicUrl: null, serverVersion: '2.0.0' })
		vi.mocked(listImmichAlbums).mockResolvedValue([{ id: 'imm-1', name: 'Immich Alps', assetCount: 8, startDate: null, endDate: null, thumbnailAssetId: null }])
	})

	it('shows current linked album actions (Sync now, Unlink) and emits create/link events', async () => {
		const wrapper = mount(TripAlbumSyncDialog, {
			props: {
				open: true,
				tripName: 'Dolomites',
				source: { kind: 'album', ref: 'Alps 2026' },
			},
			global: { stubs: { teleport: true } },
		})
		await flushPromises()

		expect(wrapper.text()).toContain('Nextcloud Photos album: Alps 2026')
		expect(wrapper.text()).toContain('keeps both sides in sync when you upload or add photos')

		const syncBtn = wrapper.findAll('button').find((b) => b.text().includes('Sync now'))
		await syncBtn!.trigger('click')
		expect(wrapper.emitted('syncNow')).toHaveLength(1)

		const unlinkBtn = wrapper.findAll('button').find((b) => b.text().includes('Unlink album'))
		await unlinkBtn!.trigger('click')
		expect(wrapper.emitted('unlink')).toHaveLength(1)

		// Default mode with photosEnabled is creating a new Photos album pre-filled with tripName.
		await wrapper.find('form').trigger('submit')
		expect(wrapper.emitted('linkPhotosAlbum')).toEqual([['Dolomites', true]])
	})

	it('shows Immich write permission notice when selecting Immich album sync', async () => {
		const wrapper = mount(TripAlbumSyncDialog, {
			props: {
				open: true,
				tripName: 'Dolomites',
				source: null,
			},
			global: { stubs: { teleport: true } },
		})
		await flushPromises()

		const immichCreateRadio = wrapper.find('input[value="immich-create"]')
		await immichCreateRadio.setValue(true)
		await flushPromises()

		expect(wrapper.text()).toContain('asset.upload, album.create and albumAsset.create')
		await wrapper.find('form').trigger('submit')
		expect(wrapper.emitted('linkImmichAlbum')).toEqual([[{ createAlbumName: 'Dolomites' }]])
	})
})
