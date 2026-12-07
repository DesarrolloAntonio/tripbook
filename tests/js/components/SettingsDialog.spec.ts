/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { PageConfig, Settings } from '../../../src/api/types.ts'

import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import SettingsDialog from '../../../src/components/SettingsDialog.vue'
import { getSettings, updateSettings } from '../../../src/api/settings.ts'
import { useSettingsStore } from '../../../src/stores/settings.ts'
import { useUiStore } from '../../../src/stores/ui.ts'

vi.mock('@nextcloud/dialogs')
vi.mock('../../../src/api/settings.ts')

const CONFIG: PageConfig = {
	mapStyleUrl: 'https://tiles.example/style',
	autofillEnabled: false,
	aiAvailable: false,
	homeSet: false,
	searchAsYouType: true,
	donationUrl: 'https://example.org/donate',
	repositoryUrl: 'https://example.org/repo',
	documentationUrl: 'https://example.org/docs',
	version: '1.2.3',
	photosEnabled: false,
	heicPreviews: true,
}

const PARIS = { lat: 48.8584, lon: 2.2945, label: 'Paris, France' }

function provideInitialState(key: string, value: unknown): void {
	const input = document.createElement('input')
	input.type = 'hidden'
	input.id = `initial-state-tripbook-${key}`
	input.value = btoa(JSON.stringify(value))
	document.body.replaceChildren(input)
	// loadState() caches what it read: forget it, so that each test reads its own state.
	Reflect.deleteProperty(window, '_nc_initial_state')
}

function settings(overrides: Partial<Settings> = {}): Settings {
	return { home: null, photoFolder: 'Tripbook', matchRadiusM: 300, version: 1, ...overrides }
}

async function openDialog(saved: Settings) {
	vi.mocked(getSettings).mockResolvedValue(saved)
	useUiStore().openSettings()
	// The picker's map is covered by the MapCanvas spec.
	const wrapper = mount(SettingsDialog, { global: { stubs: { MapCanvas: true } } })
	await flushPromises()
	return wrapper
}

type Dialog = Awaited<ReturnType<typeof openDialog>>

/** The dialog is teleported out of the wrapper, so its buttons are looked up in the page. */
function buttonNamed(name: string): HTMLButtonElement {
	const button = [...document.querySelectorAll('button')].find((candidate) => candidate.textContent?.trim() === name)
	if (button === undefined) {
		throw new Error(`No button named ${name}`)
	}
	return button
}

function failWith(missing: string): never {
	throw new Error(`No ${missing}`)
}

function folderField(wrapper: Dialog) {
	return wrapper.findAllComponents({ name: 'NcTextField' }).find((field) => field.props('label') === 'Folder') ?? failWith('the folder field')
}

describe('SettingsDialog', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		vi.resetAllMocks()
		provideInitialState('config', CONFIG)
	})

	it('saves the chosen home and then knows that a home is set', async () => {
		vi.mocked(updateSettings).mockResolvedValue(settings({ home: PARIS, version: 2 }))
		const wrapper = await openDialog(settings())
		expect(buttonNamed('Save home').disabled).toBe(true)

		wrapper.getComponent({ name: 'LocationPicker' }).vm.$emit('choose', PARIS)
		await flushPromises()
		buttonNamed('Save home').click()
		await flushPromises()

		expect(updateSettings).toHaveBeenCalledWith({ home: PARIS })
		expect(useSettingsStore().homeSet).toBe(true)
	})

	it('keeps the label of a point picked on the map empty', async () => {
		vi.mocked(updateSettings).mockResolvedValue(settings())
		const wrapper = await openDialog(settings())

		wrapper.getComponent({ name: 'LocationPicker' }).vm.$emit('pick', { lat: 10, lon: 20 })
		await flushPromises()
		buttonNamed('Save home').click()
		await flushPromises()

		expect(updateSettings).toHaveBeenCalledWith({ home: { lat: 10, lon: 20, label: null } })
	})

	it('clears the home', async () => {
		vi.mocked(updateSettings).mockResolvedValue(settings({ home: null, version: 2 }))
		const wrapper = await openDialog(settings({ home: PARIS }))

		wrapper.getComponent({ name: 'LocationPicker' }).vm.$emit('clear')
		await flushPromises()
		buttonNamed('Save home').click()
		await flushPromises()

		expect(updateSettings).toHaveBeenCalledWith({ home: null })
		expect(useSettingsStore().homeSet).toBe(false)
	})

	it('tells that drive times follow in the background', async () => {
		await openDialog(settings())

		expect(document.body.textContent).toContain('Drive times update in the background after changing home.')
	})

	it('blocks a photo folder the server would refuse', async () => {
		const wrapper = await openDialog(settings())

		folderField(wrapper).vm.$emit('update:modelValue', '../x')
		await flushPromises()

		expect(document.body.textContent).toContain('Enter a folder path such as Tripbook/Photos')
		expect(buttonNamed('Save folder').disabled).toBe(true)
		expect(updateSettings).not.toHaveBeenCalled()
	})

	it('saves a valid photo folder', async () => {
		vi.mocked(updateSettings).mockResolvedValue(settings({ photoFolder: 'Trips/Photos', version: 2 }))
		const wrapper = await openDialog(settings())

		folderField(wrapper).vm.$emit('update:modelValue', 'Trips/Photos')
		await flushPromises()
		buttonNamed('Save folder').click()
		await flushPromises()

		expect(updateSettings).toHaveBeenCalledWith({ photoFolder: 'Trips/Photos' })
	})

	it('saves how near a place must be to a stop, once it is a distance the server takes', async () => {
		vi.mocked(updateSettings).mockResolvedValue(settings({ matchRadiusM: 500, version: 2 }))
		const wrapper = await openDialog(settings())
		const field = wrapper.findAllComponents({ name: 'NcTextField' }).find((candidate) => candidate.props('label') === 'Distance in metres') ?? failWith('the distance field')
		expect(field.props('modelValue')).toBe('300')
		expect(buttonNamed('Save distance').disabled).toBe(true)

		field.vm.$emit('update:modelValue', '20')
		await flushPromises()
		expect(buttonNamed('Save distance').disabled).toBe(true)

		field.vm.$emit('update:modelValue', '500')
		await flushPromises()
		buttonNamed('Save distance').click()
		await flushPromises()

		expect(updateSettings).toHaveBeenCalledWith({ matchRadiusM: 500 })
	})

	it('shows the version and a donate button that goes to the configured address', async () => {
		await openDialog(settings())

		expect(document.body.textContent).toContain('Tripbook 1.2.3')
		const donate = [...document.querySelectorAll('a')].find((link) => link.textContent?.trim() === 'Donate')
		expect(donate?.getAttribute('href')).toBe(CONFIG.donationUrl)
	})

	it('shows no donate button while the project has no donation page', async () => {
		provideInitialState('config', { ...CONFIG, donationUrl: null })

		await openDialog(settings())

		expect([...document.querySelectorAll('a')].some((link) => link.textContent?.trim() === 'Donate')).toBe(false)
	})

	it('closes through the ui store', async () => {
		const wrapper = await openDialog(settings())

		wrapper.getComponent({ name: 'NcAppSettingsDialog' }).vm.$emit('update:open', false)

		expect(useUiStore().settingsOpen).toBe(false)
	})
})
