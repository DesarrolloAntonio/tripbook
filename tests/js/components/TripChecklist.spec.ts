/*!
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { ChecklistItem } from '../../../src/api/types.ts'

import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import TripChecklist from '../../../src/components/TripChecklist.vue'
import {
	applyChecklistItems,
	clearCheckedItems,
	createChecklistItem,
	createChecklistTemplate,
	deleteChecklistItem,
	deleteChecklistTemplate,
	listChecklist,
	listChecklistTemplates,
	updateChecklistItem,
} from '../../../src/api/checklists.ts'

vi.mock('../../../src/api/checklists.ts')

function anItem(overrides: Partial<ChecklistItem> = {}): ChecklistItem {
	return {
		id: 'item-1',
		version: 1,
		deleted: false,
		createdAt: '2026-12-28T10:00:00Z',
		updatedAt: '2026-12-28T10:00:00Z',
		tripId: 'trip-1',
		category: 'Documents',
		label: 'Passport',
		quantity: 1,
		checked: false,
		position: 0,
		...overrides,
	}
}

async function mountChecklist(items: ChecklistItem[] = []) {
	vi.mocked(listChecklist).mockResolvedValue(items)
	const wrapper = mount(TripChecklist, {
		props: { tripId: 'trip-1' },
		global: { stubs: { teleport: true } },
	})
	await flushPromises()
	return wrapper
}

describe('TripChecklist', () => {
	beforeEach(() => {
		vi.resetAllMocks()
		vi.mocked(listChecklistTemplates).mockResolvedValue([])
	})

	it('loads items, displays progress, and toggles / adds / removes / clears items', async () => {
		const initial = [
			anItem({ id: 'i1', label: 'Passport', category: 'Documents', checked: false }),
			anItem({ id: 'i2', label: 'Socks', category: 'Clothing', quantity: 3, checked: true }),
		]
		const wrapper = await mountChecklist(initial)

		expect(wrapper.find('.trip-checklist__count').text()).toBe('1 / 2')

		await wrapper.find('.trip-checklist__toggle').trigger('click')
		expect(wrapper.findAll('.trip-checklist__item')).toHaveLength(2)
		expect(wrapper.text()).toContain('×3')

		// Toggle Passport to checked.
		vi.mocked(updateChecklistItem).mockResolvedValue({ ...initial[0]!, checked: true })
		await wrapper.findAll('input[type="checkbox"]')[0]!.trigger('change')
		await flushPromises()
		expect(updateChecklistItem).toHaveBeenCalledWith('trip-1', 'i1', { checked: true })
		expect(wrapper.find('.trip-checklist__count').text()).toBe('2 / 2')

		// Add a new item.
		const created = anItem({ id: 'i3', label: 'Charger', category: 'Tech', quantity: 2 })
		vi.mocked(createChecklistItem).mockResolvedValue(created)
		await wrapper.find('.trip-checklist__input-label input').setValue('Charger')
		await wrapper.find('.trip-checklist__category-field').setValue('Tech')
		await wrapper.find('.trip-checklist__input-qty').setValue('2')
		await wrapper.find('.trip-checklist__form').trigger('submit')
		await flushPromises()
		expect(createChecklistItem).toHaveBeenCalledWith('trip-1', { label: 'Charger', category: 'Tech', quantity: 2 })
		expect(wrapper.find('.trip-checklist__count').text()).toBe('2 / 3')

		// Clear checked items.
		vi.mocked(clearCheckedItems).mockResolvedValue({ removed: 2 })
		const clearBtn = wrapper.findAll('button').find((b) => b.text().trim() === 'Clear checked')
		await clearBtn!.trigger('click')
		await flushPromises()
		expect(clearCheckedItems).toHaveBeenCalledWith('trip-1')
		expect(wrapper.findAll('.trip-checklist__item')).toHaveLength(1)

		// Delete remaining item.
		vi.mocked(deleteChecklistItem).mockResolvedValue({ id: 'i3', version: 4 })
		await wrapper.find('.trip-checklist__delete').trigger('click')
		await flushPromises()
		expect(deleteChecklistItem).toHaveBeenCalledWith('trip-1', 'i3')
		expect(wrapper.findAll('.trip-checklist__item')).toHaveLength(0)
	})

	it('applies a starter template and saves / deletes custom templates', async () => {
		const wrapper = await mountChecklist([])
		const appliedItems = [anItem({ id: 'i1', label: 'Passport', category: 'Documents' })]
		vi.mocked(applyChecklistItems).mockResolvedValue({ added: 1, items: appliedItems })

		// Open templates dialog and apply the first starter template.
		const templatesBtn = wrapper.findAll('button').find((b) => b.text().includes('Templates'))
		await templatesBtn!.trigger('click')
		await flushPromises()

		const applyBtn = wrapper.findAll('.checklist-templates__row button').find((b) => b.text().trim() === 'Apply')
		await applyBtn!.trigger('click')
		await flushPromises()
		expect(applyChecklistItems).toHaveBeenCalledWith('trip-1', expect.any(Array))
		expect(wrapper.findAll('.trip-checklist__item')).toHaveLength(1)

		// Save current checklist as a custom template.
		const savedTpl = {
			id: 'tpl-1',
			version: 2,
			deleted: false,
			createdAt: '2026-12-28T10:00:00Z',
			updatedAt: '2026-12-28T10:00:00Z',
			name: 'My trip',
			items: [{ category: 'Documents', label: 'Passport', quantity: 1 }],
		}
		vi.mocked(createChecklistTemplate).mockResolvedValue(savedTpl)
		const saveBtn = wrapper.findAll('button').find((b) => b.text().includes('Save as template'))
		await saveBtn!.trigger('click')
		await wrapper.find('.trip-checklist__save-template input').setValue('My trip')
		await wrapper.find('.trip-checklist__save-template').trigger('submit')
		await flushPromises()
		expect(createChecklistTemplate).toHaveBeenCalledWith('My trip', [{ category: 'Documents', label: 'Passport', quantity: 1 }])

		// Open templates dialog and delete the saved custom template.
		vi.mocked(listChecklistTemplates).mockResolvedValue([savedTpl])
		vi.mocked(deleteChecklistTemplate).mockResolvedValue({ id: 'tpl-1', version: 3 })
		await templatesBtn!.trigger('click')
		await flushPromises()
		await wrapper.find('button[aria-label="Delete template My trip"]').trigger('click')
		await flushPromises()
		expect(deleteChecklistTemplate).toHaveBeenCalledWith('tpl-1')
	})
})
