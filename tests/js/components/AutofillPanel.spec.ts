/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { VueWrapper } from '@vue/test-utils'
import type { Autofill, AutofillDraft, PageConfig, PhotoSuggestion } from '../../../src/api/types.ts'

import { showError } from '@nextcloud/dialogs'
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import PlaceFormModal from '../../../src/components/PlaceFormModal.vue'
import { getAutofill, startAutofill } from '../../../src/api/autofill.ts'
import { ApiError } from '../../../src/api/http.ts'
import { listMemberships } from '../../../src/api/memberships.ts'
import { importPhoto, listPhotos } from '../../../src/api/photos.ts'
import { createPlace, listPlaces } from '../../../src/api/places.ts'
import { listTags } from '../../../src/api/tags.ts'
import { POLL_INTERVAL_MS, POLL_TIMEOUT_MS } from '../../../src/composables/useAutofill.ts'
import { routes } from '../../../src/router.ts'
import { aPlace } from '../fixtures.ts'

vi.mock('@nextcloud/dialogs')
vi.mock('../../../src/api/autofill.ts')
vi.mock('../../../src/api/places.ts')
vi.mock('../../../src/api/memberships.ts')
vi.mock('../../../src/api/photos.ts')
vi.mock('../../../src/api/tags.ts')
vi.mock('../../../src/stores/stats.ts', () => ({ useStatsStore: () => ({ reload: vi.fn() }) }))

/** The page configuration the settings store hands out. */
const pageConfig = vi.hoisted(() => ({ current: {} as PageConfig }))

vi.mock('../../../src/stores/settings.ts', () => ({ useSettingsStore: () => ({ config: pageConfig.current }) }))

const CONFIG: PageConfig = {
	mapStyleUrl: 'https://tiles.example/style',
	autofillEnabled: true,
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

function aSuggestion(name: string): PhotoSuggestion {
	return {
		thumbUrl: `https://upload.example/thumb/${name}.jpg`,
		fullUrl: `https://upload.example/full/${name}.jpg`,
		pageUrl: `https://commons.example/File:${name}.jpg`,
		author: `<b>${name} author</b>`,
		license: 'CC BY-SA 4.0',
		licenseUrl: 'https://licenses.example/by-sa/4.0',
	}
}

const DRAFT: AutofillDraft = {
	name: 'Eiffel Tower',
	latitude: 48.8584,
	longitude: 2.2945,
	locationText: 'Paris, France',
	category: 'place',
	description: 'An iron lattice tower.',
	tags: [],
	link: null,
	photoSuggestions: [aSuggestion('first'), aSuggestion('second'), aSuggestion('third')],
	fieldSources: { name: 'osm', locationText: 'osm', description: 'wikipedia', category: 'ai' },
}

const DONE: Autofill = {
	status: 'done',
	draft: DRAFT,
	sources: [
		{ kind: 'osm', url: 'https://osm.example/1' },
		{ kind: 'wikipedia', url: 'https://wiki.example/Eiffel' },
		{ kind: 'ai', url: null },
	],
}

async function mountNewPlaceForm(config: PageConfig = CONFIG) {
	pageConfig.current = config
	const router = createRouter({ history: createMemoryHistory(), routes })
	await router.push('/place/new')
	const wrapper = mount(PlaceFormModal, {
		props: { placeId: null },
		global: { plugins: [router], stubs: { MapCanvas: true, teleport: true } },
	})
	await flushPromises()
	return wrapper
}

function textField(wrapper: VueWrapper, label: string) {
	const field = wrapper.findAllComponents({ name: 'NcTextField' }).find((candidate) => candidate.props('label') === label)
	if (field === undefined) {
		throw new Error(`No text field labelled ${label}`)
	}
	return field
}

async function clickButton(wrapper: VueWrapper, text: string): Promise<void> {
	await wrapper.findAll('button').find((button) => button.text() === text)?.trigger('click')
	await flushPromises()
}

/** Searches the web for `query` and lets the polling finish. */
async function fillInFromTheWeb(wrapper: VueWrapper, query: string): Promise<void> {
	await textField(wrapper, 'Fill in from the web').find('input').setValue(query)
	await clickButton(wrapper, 'Fill in')
	await vi.advanceTimersByTimeAsync(POLL_INTERVAL_MS)
	await flushPromises()
}

async function chooseSuggestions(wrapper: VueWrapper, names: string[]): Promise<void> {
	for (const name of names) {
		const item = wrapper.findAll('.photo-suggestions__item').find((candidate) => candidate.text().includes(`${name} author`))
		await item?.find('input[type="checkbox"]').setValue(true)
	}
}

describe('autofill in the place form', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		vi.resetAllMocks()
		vi.useFakeTimers({ shouldAdvanceTime: true })
		vi.mocked(listTags).mockResolvedValue([])
		vi.mocked(listPlaces).mockResolvedValue({ items: [], hiddenNoTravel: 0 })
		vi.mocked(listMemberships).mockResolvedValue([])
		vi.mocked(listPhotos).mockResolvedValue([])
		vi.mocked(startAutofill).mockResolvedValue({ id: 'job-1' })
		vi.mocked(getAutofill).mockResolvedValue(DONE)
	})

	afterEach(() => {
		vi.useRealTimers()
	})

	it('is not offered when the administrator turned it off', async () => {
		const wrapper = await mountNewPlaceForm({ ...CONFIG, autofillEnabled: false })

		expect(wrapper.text()).not.toContain('Fill in from the web')
	})

	it('fills the blank fields and says where each value came from', async () => {
		const wrapper = await mountNewPlaceForm()

		await fillInFromTheWeb(wrapper, 'Eiffel Tower')

		expect(textField(wrapper, 'Name').props('modelValue')).toBe('Eiffel Tower')
		expect(textField(wrapper, 'Address or area').props('modelValue')).toBe('Paris, France')
		const filled = wrapper.find('[aria-label="Filled in from the web"]').text()
		expect(filled).toContain('Name OSM')
		expect(filled).toContain('Description Wikipedia')
		const links = wrapper.findAll('[aria-label="Sources"] a')
		expect(links.map((link) => link.attributes('href'))).toEqual(['https://osm.example/1', 'https://wiki.example/Eiffel'])
	})

	it('keeps what the user typed', async () => {
		const wrapper = await mountNewPlaceForm()
		await textField(wrapper, 'Name').find('input').setValue('My tower')

		await fillInFromTheWeb(wrapper, 'Eiffel Tower')

		expect(textField(wrapper, 'Name').props('modelValue')).toBe('My tower')
		expect(textField(wrapper, 'Address or area').props('modelValue')).toBe('Paris, France')
		expect(wrapper.find('[aria-label="Filled in from the web"]').text()).not.toContain('Name')
	})

	it('names the AI only when the server has one', async () => {
		const withoutAi = await mountNewPlaceForm()
		await fillInFromTheWeb(withoutAi, 'Eiffel Tower')
		expect(withoutAi.find('.autofill-sources').text()).not.toContain('AI')

		const withAi = await mountNewPlaceForm({ ...CONFIG, aiAvailable: true })
		await fillInFromTheWeb(withAi, 'Eiffel Tower')
		expect(withAi.find('.autofill-sources').text()).toContain('Category AI')
	})

	it('shows the photo suggestions with their credit as text and safe links', async () => {
		const wrapper = await mountNewPlaceForm()

		await fillInFromTheWeb(wrapper, 'Eiffel Tower')

		const first = wrapper.findAll('.photo-suggestions__item')[0]
		expect(first?.find('img').attributes('src')).toBe('https://upload.example/thumb/first.jpg')
		expect(first?.text()).toContain('<b>first author</b>')
		expect(first?.find('b').exists()).toBe(false)
		const licenseLink = first?.findAll('a')[1]
		expect(licenseLink?.text()).toBe('CC BY-SA 4.0')
		expect(licenseLink?.attributes('href')).toBe('https://licenses.example/by-sa/4.0')
		expect(licenseLink?.attributes('rel')).toBe('noopener noreferrer')
		expect(licenseLink?.attributes('target')).toBe('_blank')
	})

	it('imports the chosen suggestions after the place is saved, in order', async () => {
		vi.mocked(createPlace).mockResolvedValue(aPlace({ id: 'new-place' }))
		vi.mocked(importPhoto).mockResolvedValue({} as never)
		const wrapper = await mountNewPlaceForm()
		await fillInFromTheWeb(wrapper, 'Eiffel Tower')
		await chooseSuggestions(wrapper, ['third', 'first'])

		expect(importPhoto).not.toHaveBeenCalled()
		await wrapper.find('form').trigger('submit')
		await flushPromises()

		expect(createPlace).toHaveBeenCalledTimes(1)
		const imported = vi.mocked(importPhoto).mock.calls.map(([placeId, suggestion]) => [placeId, suggestion.fullUrl])
		expect(imported).toEqual([
			['new-place', 'https://upload.example/full/first.jpg'],
			['new-place', 'https://upload.example/full/third.jpg'],
		])
	})

	it('reports the photos that could not be imported and imports the rest', async () => {
		vi.mocked(createPlace).mockResolvedValue(aPlace({ id: 'new-place' }))
		vi.mocked(importPhoto).mockRejectedValueOnce(new ApiError(502, 'Download failed')).mockResolvedValue({} as never)
		const wrapper = await mountNewPlaceForm()
		await fillInFromTheWeb(wrapper, 'Eiffel Tower')
		await chooseSuggestions(wrapper, ['first', 'second'])

		await wrapper.find('form').trigger('submit')
		await flushPromises()

		expect(importPhoto).toHaveBeenCalledTimes(2)
		expect(showError).toHaveBeenCalledWith('Could not import 1 photo')
	})

	it('offers to keep waiting when the draft takes too long', async () => {
		vi.mocked(getAutofill).mockResolvedValue({ status: 'running', draft: null, sources: [] })
		const wrapper = await mountNewPlaceForm()

		await fillInFromTheWeb(wrapper, 'Eiffel Tower')
		await vi.advanceTimersByTimeAsync(POLL_TIMEOUT_MS)
		await flushPromises()

		expect(wrapper.text()).toContain('This is taking longer than usual.')
		const keepWaiting = wrapper.findAll('button').find((button) => button.text() === 'Keep waiting')
		expect(keepWaiting).toBeDefined()
		expect(wrapper.findAll('button').some((button) => button.text() === 'Try again')).toBe(false)
		await keepWaiting?.trigger('click')
		expect(wrapper.find('[role="status"]').text()).toContain('Looking it up…')
	})

	it('says so when the server turned the autofill off', async () => {
		vi.mocked(startAutofill).mockRejectedValue(new ApiError(403, 'autofill disabled', undefined, { autofill: 'disabled' }))
		const wrapper = await mountNewPlaceForm()

		await fillInFromTheWeb(wrapper, 'Eiffel Tower')

		expect(wrapper.text()).toContain('Filling in from the web is turned off on this server.')
	})
})
