/*!
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { TripExpense } from '../../../src/api/types.ts'

import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import TripExpenses from '../../../src/components/TripExpenses.vue'
import { createExpense, deleteExpense, listExpenses, updateExpense, uploadExpenseAttachment } from '../../../src/api/expenses.ts'
import { pickFiles } from '../../../src/utils/pickFiles.ts'

vi.mock('@nextcloud/dialogs')
vi.mock('../../../src/api/expenses.ts')
vi.mock('../../../src/utils/pickFiles.ts')

function anExpense(overrides: Partial<TripExpense> = {}): TripExpense {
	return {
		id: 'e-1',
		version: 1,
		deleted: false,
		createdAt: '2026-12-28T10:00:00Z',
		updatedAt: '2026-12-28T10:00:00Z',
		tripId: 'trip-1',
		category: 'food',
		title: 'Dinner in Zermatt',
		amount: 85.5,
		currency: 'EUR',
		date: '2026-08-12',
		notes: 'Fondue for two',
		bookingId: null,
		fileIds: [42],
		attachments: [{ fileId: 42, name: 'receipt.pdf', mime: 'application/pdf', size: 1024, etag: 'abc123', missing: false }],
		position: 0,
		...overrides,
	}
}

async function mountExpenses(
	initial: TripExpense[] = [],
	props: { budgetAmount?: number | null, budgetCurrency?: string | null, daysCount?: number } = {},
) {
	vi.mocked(listExpenses).mockResolvedValue(initial)
	const wrapper = mount(TripExpenses, {
		props: { tripId: 'trip-1', defaultDate: '2026-08-12', ...props },
		global: { stubs: { teleport: true } },
	})
	await flushPromises()
	return wrapper
}

describe('TripExpenses', () => {
	beforeEach(() => {
		vi.resetAllMocks()
	})

	it('displays budget progress, daily average, category breakdown, and clickable Nextcloud Files receipts', async () => {
		const expenses = [
			anExpense({
				id: 'e-1',
				category: 'lodging',
				title: 'Mountain Hotel',
				amount: 400,
				currency: 'EUR',
				fileIds: [42, 99],
				attachments: [
					{ fileId: 42, name: 'hotel-invoice.pdf', mime: 'application/pdf', size: 1024, etag: 'abc', missing: false },
					{ fileId: 99, name: '', mime: null, size: null, etag: null, missing: true },
				],
			}),
			anExpense({
				id: 'e-2',
				category: 'food',
				title: 'Lunch',
				amount: 100,
				currency: 'EUR',
				fileIds: [],
				attachments: [],
			}),
			anExpense({
				id: 'e-3',
				category: 'transport',
				title: 'Swiss train',
				amount: 50,
				currency: 'CHF',
				fileIds: [],
				attachments: [],
			}),
		]
		const wrapper = await mountExpenses(expenses, {
			budgetAmount: 1000,
			budgetCurrency: 'EUR',
			daysCount: 5,
		})

		expect(wrapper.find('.trip-expenses__summary-pill').text()).toContain('500')
		expect(wrapper.find('.trip-expenses__summary-pill').text()).toContain('1,000')
		await wrapper.find('.trip-expenses__toggle').trigger('click')

		expect(wrapper.find('[role="progressbar"]').attributes('aria-valuenow')).toBe('50')
		expect(wrapper.text()).toContain('(50%)')
		expect(wrapper.text()).toContain('remaining')
		expect(wrapper.text()).toContain('/ day')
		expect(wrapper.text()).toContain('Other currencies:')
		expect(wrapper.findAll('.trip-expenses__breakdown-row')).toHaveLength(2)
		expect(wrapper.find('.trip-expenses__file-link').attributes('href')).toContain('/f/42')
		expect(wrapper.find('.trip-expenses__file-link').text()).toContain('hotel-invoice.pdf')
		expect(wrapper.find('.trip-expenses__file-missing').text()).toContain('File no longer in Files')
	})

	it('emits saveBudget when setting and clearing a trip budget (including custom currencies)', async () => {
		const wrapper = await mountExpenses([], { budgetAmount: null, budgetCurrency: null })

		const setBtn = wrapper.findAll('button').find((b) => b.text().includes('Set budget'))
		await setBtn!.trigger('click')
		await flushPromises()

		await wrapper.find('.trip-expenses__budget-form input[type="number"]').setValue('1500')
		await wrapper.find('.trip-expenses__budget-form select').setValue('CHF')
		await wrapper.find('.trip-expenses__budget-form').trigger('submit')
		expect(wrapper.emitted('saveBudget')).toEqual([[1500, 'CHF']])

		await wrapper.setProps({ budgetAmount: 1500, budgetCurrency: 'CHF' })
		const editBtn = wrapper.findAll('button').find((b) => b.text().includes('Edit budget'))
		await editBtn!.trigger('click')
		await wrapper.find('.trip-expenses__budget-form select').setValue('__custom__')
		await wrapper.find('.trip-expenses__budget-form input[type="text"]').setValue('bgn')
		await wrapper.find('.trip-expenses__budget-form').trigger('submit')
		expect(wrapper.emitted('saveBudget')?.[1]).toEqual([1500, 'BGN'])

		await editBtn!.trigger('click')
		const clearBtn = wrapper.findAll('button').find((b) => b.text().includes('Clear budget'))
		await clearBtn!.trigger('click')
		expect(wrapper.emitted('saveBudget')?.[2]).toEqual([null, null])
	})

	it('creates an expense with a Nextcloud Files receipt, edits it, and deletes it', async () => {
		const wrapper = await mountExpenses([])
		vi.mocked(pickFiles).mockResolvedValue([{ id: 77, name: 'cafe.pdf', path: '/Receipts/cafe.pdf', mime: 'application/pdf' }])
		const created = anExpense({
			id: 'e-new',
			category: 'food',
			title: 'Alpine Cafe',
			amount: 18.5,
			currency: 'EUR',
			fileIds: [77],
			attachments: [{ fileId: 77, name: 'cafe.pdf', mime: 'application/pdf', size: 512, etag: 'def', missing: false }],
		})
		vi.mocked(createExpense).mockResolvedValue(created)

		const addBtn = wrapper.findAll('button').find((b) => b.text().includes('Add expense'))
		await addBtn!.trigger('click')
		await flushPromises()

		const attachBtn = wrapper.findAll('button').find((b) => b.text().includes('Attach from Files'))
		await attachBtn!.trigger('click')
		await flushPromises()
		expect(wrapper.find('.expense-form__file-name').text()).toBe('cafe.pdf')

		await wrapper.findComponent({ name: 'ExpenseDialog' }).vm.$emit('save', {
			category: 'food',
			title: 'Alpine Cafe',
			amount: 18.5,
			currency: 'EUR',
			fileIds: [77],
		})
		await flushPromises()
		expect(createExpense).toHaveBeenCalledWith('trip-1', {
			category: 'food',
			title: 'Alpine Cafe',
			amount: 18.5,
			currency: 'EUR',
			fileIds: [77],
		})
		expect(wrapper.findAll('.trip-expenses__card')).toHaveLength(1)

		// Edit existing expense.
		const updated = { ...created, title: 'Alpine Cafe & Bakery', amount: 22 }
		vi.mocked(updateExpense).mockResolvedValue(updated)
		await wrapper.find('button[aria-label="Edit Alpine Cafe"]').trigger('click')
		await flushPromises()
		await wrapper.findComponent({ name: 'ExpenseDialog' }).vm.$emit('save', { title: 'Alpine Cafe & Bakery', amount: 22 })
		await flushPromises()
		expect(updateExpense).toHaveBeenCalledWith('trip-1', 'e-new', { title: 'Alpine Cafe & Bakery', amount: 22 })
		expect(wrapper.text()).toContain('Alpine Cafe & Bakery')

		// Delete expense.
		vi.mocked(deleteExpense).mockResolvedValue({ id: 'e-new', version: 2 })
		await wrapper.find('button[aria-label="Delete Alpine Cafe & Bakery"]').trigger('click')
		await flushPromises()
		expect(deleteExpense).toHaveBeenCalledWith('trip-1', 'e-new')
		expect(wrapper.findAll('.trip-expenses__card')).toHaveLength(0)
	})

	it('uploads pending receipt files when saving an expense', async () => {
		const wrapper = await mountExpenses([])
		const created = anExpense({ id: 'e-up', title: 'Trattoria', fileIds: [], attachments: [] })
		const withReceipt = anExpense({
			id: 'e-up',
			title: 'Trattoria',
			fileIds: [88],
			attachments: [{ fileId: 88, name: 'bill.jpg', mime: 'image/jpeg', size: 256, etag: 'etag-1', missing: false }],
		})
		vi.mocked(createExpense).mockResolvedValue(created)
		vi.mocked(uploadExpenseAttachment).mockResolvedValue(withReceipt)

		const addBtn = wrapper.findAll('button').find((b) => b.text().includes('Add expense'))
		await addBtn!.trigger('click')
		await flushPromises()

		const file = new File(['jpg-bytes'], 'bill.jpg', { type: 'image/jpeg' })
		await wrapper.findComponent({ name: 'ExpenseDialog' }).vm.$emit('save', {
			category: 'food',
			title: 'Trattoria',
			amount: 48,
			currency: 'EUR',
			fileIds: [],
		}, [file])
		await flushPromises()

		expect(uploadExpenseAttachment).toHaveBeenCalledWith('trip-1', 'e-up', file)
		expect(wrapper.find('.trip-expenses__file-link').text()).toContain('bill.jpg')
	})
})
