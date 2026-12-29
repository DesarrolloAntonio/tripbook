<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { Component } from 'vue'
import type { ExpenseCategory, TripExpense, TripExpenseFields } from '../api/types.ts'

import { generateUrl } from '@nextcloud/router'
import { computed, ref, watch } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import LodgingIcon from 'vue-material-design-icons/BedOutline.vue'
import CollapseIcon from 'vue-material-design-icons/ChevronDown.vue'
import ExpandIcon from 'vue-material-design-icons/ChevronRight.vue'
import FileIcon from 'vue-material-design-icons/FileDocumentOutline.vue'
import EditIcon from 'vue-material-design-icons/PencilOutline.vue'
import PlusIcon from 'vue-material-design-icons/Plus.vue'
import ShoppingIcon from 'vue-material-design-icons/ShoppingOutline.vue'
import FoodIcon from 'vue-material-design-icons/SilverwareForkKnife.vue'
import OtherIcon from 'vue-material-design-icons/TagOutline.vue'
import ActivityIcon from 'vue-material-design-icons/TicketOutline.vue'
import TransportIcon from 'vue-material-design-icons/TrainCar.vue'
import DeleteIcon from 'vue-material-design-icons/TrashCanOutline.vue'
import WalletIcon from 'vue-material-design-icons/WalletOutline.vue'
import ExpenseDialog from './ExpenseDialog.vue'
import { createExpense, deleteExpense, listExpenses, updateExpense } from '../api/expenses.ts'
import { t } from '../l10n.ts'
import { ICON_SIZE } from '../models/ui.ts'
import { reportError } from '../reportError.ts'

const props = defineProps<{
	tripId: string
	defaultDate?: string | null
	budgetAmount?: number | null
	budgetCurrency?: string | null
	daysCount?: number
	savingBudget?: boolean
	printing?: boolean
}>()

const emit = defineEmits<{
	saveBudget: [budgetAmount: number | null, budgetCurrency: string | null]
}>()

const COMMON_CURRENCIES = [
	'EUR',
	'USD',
	'GBP',
	'CHF',
	'JPY',
	'CAD',
	'AUD',
	'MXN',
	'BRL',
	'NOK',
	'SEK',
	'DKK',
	'PLN',
	'CZK',
	'HUF',
	'MAD',
	'THB',
	'TRY',
	'INR',
	'CNY',
]

const CATEGORY_ICONS: Record<ExpenseCategory, Component> = {
	lodging: LodgingIcon,
	transport: TransportIcon,
	food: FoodIcon,
	activity: ActivityIcon,
	shopping: ShoppingIcon,
	other: OtherIcon,
}

const expenses = ref<TripExpense[]>([])
const expanded = ref(false)
const loaded = ref(false)
const dialogOpen = ref(false)
const editing = ref<TripExpense | null>(null)
const saving = ref(false)

const editingBudget = ref(false)
const budgetAmountInput = ref<string | number>('')
const budgetCurrencyInput = ref('EUR')

const hasBudget = computed(() => {
	return props.budgetAmount !== null
		&& props.budgetAmount !== undefined
		&& props.budgetAmount > 0
		&& props.budgetCurrency !== null
		&& props.budgetCurrency !== undefined
})

const totalCount = computed(() => expenses.value.length)

function categoryLabel(category: ExpenseCategory): string {
	switch (category) {
		case 'lodging': return t('tripbook', 'Lodging')
		case 'transport': return t('tripbook', 'Transport')
		case 'food': return t('tripbook', 'Food & drink')
		case 'activity': return t('tripbook', 'Activity')
		case 'shopping': return t('tripbook', 'Shopping')
		default: return t('tripbook', 'Other')
	}
}

function formatMoney(amount: number, currency: string): string {
	try {
		return new Intl.NumberFormat(undefined, {
			style: 'currency',
			currency,
			minimumFractionDigits: 2,
			maximumFractionDigits: 2,
		}).format(amount)
	} catch {
		return `${amount.toFixed(2)} ${currency}`
	}
}

function fileHref(fileId: number): string {
	return generateUrl(`/f/${fileId}`)
}

const currencyTotals = computed(() => {
	const centsByCurrency = new Map<string, number>()
	for (const expense of expenses.value) {
		const prev = centsByCurrency.get(expense.currency) ?? 0
		centsByCurrency.set(expense.currency, prev + Math.round(expense.amount * 100))
	}
	return [...centsByCurrency.entries()].map(([currency, cents]) => ({
		currency,
		amount: cents / 100,
	}))
})

const budgetSpent = computed(() => {
	if (!hasBudget.value || !props.budgetCurrency) {
		return 0
	}
	return currencyTotals.value.find((entry) => entry.currency === props.budgetCurrency)?.amount ?? 0
})

const otherCurrencyTotals = computed(() => {
	if (!hasBudget.value || !props.budgetCurrency) {
		return []
	}
	return currencyTotals.value.filter((entry) => entry.currency !== props.budgetCurrency)
})

const budgetPercent = computed(() => {
	if (!hasBudget.value || !props.budgetAmount) {
		return 0
	}
	return Math.round((budgetSpent.value / props.budgetAmount) * 100)
})

const budgetBarWidth = computed(() => Math.min(100, Math.max(0, budgetPercent.value)))

const budgetState = computed<'ok' | 'warning' | 'over'>(() => {
	if (!hasBudget.value || !props.budgetAmount) {
		return 'ok'
	}
	if (budgetSpent.value > props.budgetAmount) {
		return 'over'
	}
	if (budgetSpent.value / props.budgetAmount >= 0.8) {
		return 'warning'
	}
	return 'ok'
})

const budgetDifference = computed(() => {
	if (!hasBudget.value || !props.budgetAmount) {
		return 0
	}
	return Math.round((props.budgetAmount - budgetSpent.value) * 100) / 100
})

const headerSummary = computed(() => {
	if (hasBudget.value && props.budgetAmount && props.budgetCurrency) {
		const main = `${formatMoney(budgetSpent.value, props.budgetCurrency)} / ${formatMoney(props.budgetAmount, props.budgetCurrency)}`
		if (otherCurrencyTotals.value.length === 0) {
			return main
		}
		const extra = otherCurrencyTotals.value.map((entry) => formatMoney(entry.amount, entry.currency)).join(' + ')
		return `${main} (+ ${extra})`
	}
	if (currencyTotals.value.length > 0) {
		return currencyTotals.value.map((entry) => formatMoney(entry.amount, entry.currency)).join(' · ')
	}
	return null
})

const breakdownCurrency = computed(() => {
	if (hasBudget.value && props.budgetCurrency && budgetSpent.value > 0) {
		return props.budgetCurrency
	}
	return currencyTotals.value[0]?.currency ?? null
})

const categoryBreakdown = computed(() => {
	const currency = breakdownCurrency.value
	if (currency === null) {
		return []
	}
	const centsByCategory = new Map<ExpenseCategory, number>()
	let totalCents = 0
	for (const expense of expenses.value) {
		if (expense.currency !== currency) {
			continue
		}
		const cents = Math.round(expense.amount * 100)
		totalCents += cents
		centsByCategory.set(expense.category, (centsByCategory.get(expense.category) ?? 0) + cents)
	}
	if (totalCents === 0) {
		return []
	}
	return [...centsByCategory.entries()]
		.sort((a, b) => b[1] - a[1])
		.map(([category, cents]) => ({
			category,
			amount: cents / 100,
			currency,
			percent: Math.round((cents / totalCents) * 100),
		}))
})

const dailyAverageText = computed(() => {
	const days = props.daysCount ?? 0
	if (days <= 0) {
		return null
	}
	if (hasBudget.value && props.budgetCurrency && budgetSpent.value > 0) {
		return t('tripbook', '~{amount} / day', { amount: formatMoney(budgetSpent.value / days, props.budgetCurrency) })
	}
	if (currencyTotals.value.length === 1) {
		const only = currencyTotals.value[0]!
		return t('tripbook', '~{amount} / day', { amount: formatMoney(only.amount / days, only.currency) })
	}
	return null
})

const defaultExpenseCurrency = computed(() => props.budgetCurrency || currencyTotals.value[0]?.currency || 'EUR')

const parsedBudgetAmount = computed(() => {
	const raw = String(budgetAmountInput.value).trim().replace(',', '.')
	if (raw === '') {
		return null
	}
	const value = Number(raw)
	if (!Number.isFinite(value) || value <= 0) {
		return null
	}
	return Math.round(value * 100) / 100
})

const normalizedBudgetCurrency = computed(() => budgetCurrencyInput.value.trim().toUpperCase())
const validBudget = computed(() => parsedBudgetAmount.value !== null && /^[A-Z]{3}$/.test(normalizedBudgetCurrency.value))

async function load(tripId: string): Promise<void> {
	loaded.value = false
	expenses.value = []
	try {
		const fetched = await listExpenses(tripId)
		if (tripId === props.tripId) {
			expenses.value = fetched
			loaded.value = true
		}
	} catch (error) {
		reportError(t('tripbook', 'Could not load expenses'), error)
	}
}

watch(() => props.tripId, (id) => {
	expanded.value = false
	dialogOpen.value = false
	editing.value = null
	editingBudget.value = false
	void load(id)
}, { immediate: true })

function openCreate(): void {
	editing.value = null
	dialogOpen.value = true
}

function openEdit(expense: TripExpense): void {
	editing.value = expense
	dialogOpen.value = true
}

function openBudgetEditor(): void {
	budgetAmountInput.value = hasBudget.value && props.budgetAmount ? props.budgetAmount.toFixed(2) : ''
	budgetCurrencyInput.value = defaultExpenseCurrency.value
	editingBudget.value = true
	expanded.value = true
}

function submitBudget(): void {
	if (!validBudget.value || parsedBudgetAmount.value === null || props.savingBudget) {
		return
	}
	emit('saveBudget', parsedBudgetAmount.value, normalizedBudgetCurrency.value)
	editingBudget.value = false
}

function clearBudget(): void {
	if (props.savingBudget) {
		return
	}
	emit('saveBudget', null, null)
	editingBudget.value = false
}

async function saveExpense(fields: TripExpenseFields): Promise<void> {
	if (saving.value) {
		return
	}
	saving.value = true
	try {
		if (editing.value !== null) {
			const updated = await updateExpense(props.tripId, editing.value.id, fields)
			expenses.value = expenses.value.map((e) => e.id === updated.id ? updated : e)
		} else {
			const created = await createExpense(props.tripId, fields)
			expenses.value = [...expenses.value, created]
		}
		expanded.value = true
		dialogOpen.value = false
		editing.value = null
	} catch (error) {
		reportError(t('tripbook', 'Could not save the expense'), error)
	} finally {
		saving.value = false
	}
}

async function removeExpense(expense: TripExpense): Promise<void> {
	try {
		await deleteExpense(props.tripId, expense.id)
		expenses.value = expenses.value.filter((e) => e.id !== expense.id)
	} catch (error) {
		reportError(t('tripbook', 'Could not delete the expense'), error)
	}
}
</script>

<template>
	<section
		v-if="!props.printing || totalCount > 0 || hasBudget"
		class="trip-expenses"
		:aria-label="t('tripbook', 'Budget & expenses')">
		<div class="trip-expenses__header">
			<button
				type="button"
				class="trip-expenses__toggle"
				:aria-expanded="expanded || Boolean(props.printing)"
				@click="expanded = !expanded">
				<CollapseIcon v-if="expanded || props.printing" :size="ICON_SIZE" aria-hidden="true" />
				<ExpandIcon v-else :size="ICON_SIZE" aria-hidden="true" />
				<WalletIcon :size="ICON_SIZE" aria-hidden="true" />
				<span class="trip-expenses__title">{{ t('tripbook', 'Budget & expenses') }}</span>
				<span v-if="headerSummary" class="trip-expenses__summary-pill">{{ headerSummary }}</span>
			</button>
			<div v-if="!props.printing" class="trip-expenses__header-actions">
				<NcButton size="small" variant="tertiary" @click="openBudgetEditor">
					{{ hasBudget ? t('tripbook', 'Edit budget') : t('tripbook', 'Set budget') }}
				</NcButton>
				<NcButton size="small" variant="tertiary" @click="openCreate">
					<template #icon>
						<PlusIcon :size="18" />
					</template>
					{{ t('tripbook', 'Add expense') }}
				</NcButton>
			</div>
		</div>

		<div v-if="expanded || props.printing" class="trip-expenses__body">
			<form v-if="editingBudget && !props.printing" class="trip-expenses__budget-form" @submit.prevent="submitBudget">
				<label class="trip-expenses__budget-field">
					<span class="trip-expenses__field-label">{{ t('tripbook', 'Trip budget') }}</span>
					<input
						v-model="budgetAmountInput"
						type="number"
						step="0.01"
						min="0.01"
						inputmode="decimal"
						class="trip-expenses__input"
						placeholder="1000.00"
						required>
				</label>
				<label class="trip-expenses__budget-field trip-expenses__budget-field--currency">
					<span class="trip-expenses__field-label">{{ t('tripbook', 'Currency') }}</span>
					<input
						v-model="budgetCurrencyInput"
						type="text"
						maxlength="3"
						list="tripbook-budget-currencies"
						class="trip-expenses__input trip-expenses__input--currency"
						placeholder="EUR"
						required>
					<datalist id="tripbook-budget-currencies">
						<option v-for="code in COMMON_CURRENCIES" :key="code" :value="code" />
					</datalist>
				</label>
				<div class="trip-expenses__budget-actions">
					<NcButton
						type="submit"
						size="small"
						variant="primary"
						:disabled="!validBudget || Boolean(props.savingBudget)">
						{{ t('tripbook', 'Save') }}
					</NcButton>
					<NcButton
						v-if="hasBudget"
						type="button"
						size="small"
						variant="tertiary"
						:disabled="Boolean(props.savingBudget)"
						@click="clearBudget">
						{{ t('tripbook', 'Clear budget') }}
					</NcButton>
					<NcButton
						type="button"
						size="small"
						variant="tertiary"
						@click="editingBudget = false">
						{{ t('tripbook', 'Cancel') }}
					</NcButton>
				</div>
			</form>

			<div v-if="hasBudget || totalCount > 0" class="trip-expenses__overview">
				<div v-if="hasBudget && props.budgetAmount && props.budgetCurrency" class="trip-expenses__budget-box">
					<div class="trip-expenses__budget-numbers">
						<span class="trip-expenses__budget-spent">
							<strong>{{ formatMoney(budgetSpent, props.budgetCurrency) }}</strong>
							/ {{ formatMoney(props.budgetAmount, props.budgetCurrency) }}
							<span class="trip-expenses__budget-pct">({{ budgetPercent }}%)</span>
						</span>
						<span
							class="trip-expenses__budget-status"
							:class="`trip-expenses__budget-status--${budgetState}`">
							{{ budgetDifference >= 0
								? t('tripbook', '{amount} remaining', { amount: formatMoney(budgetDifference, props.budgetCurrency) })
								: t('tripbook', '{amount} over budget', { amount: formatMoney(Math.abs(budgetDifference), props.budgetCurrency) }) }}
						</span>
						<span v-if="dailyAverageText" class="trip-expenses__daily">
							{{ dailyAverageText }}
						</span>
					</div>
					<div
						class="trip-expenses__progress"
						role="progressbar"
						:aria-valuenow="budgetBarWidth"
						aria-valuemin="0"
						aria-valuemax="100"
						:aria-label="t('tripbook', 'Budget used')">
						<div
							class="trip-expenses__progress-bar"
							:class="`trip-expenses__progress-bar--${budgetState}`"
							:style="{ width: `${budgetBarWidth}%` }" />
					</div>
					<p v-if="otherCurrencyTotals.length > 0" class="trip-expenses__other-currencies">
						{{ t('tripbook', 'Other currencies: {totals}', {
							totals: otherCurrencyTotals.map((entry) => formatMoney(entry.amount, entry.currency)).join(' · '),
						}) }}
					</p>
				</div>

				<div v-else-if="currencyTotals.length > 0" class="trip-expenses__totals-row">
					<span class="trip-expenses__totals-value">
						{{ t('tripbook', 'Total spent: {totals}', {
							totals: currencyTotals.map((entry) => formatMoney(entry.amount, entry.currency)).join(' · '),
						}) }}
					</span>
					<span v-if="dailyAverageText" class="trip-expenses__daily">
						{{ dailyAverageText }}
					</span>
				</div>

				<ul v-if="categoryBreakdown.length > 0" class="trip-expenses__breakdown">
					<li v-for="item in categoryBreakdown" :key="item.category" class="trip-expenses__breakdown-row">
						<span class="trip-expenses__breakdown-label">
							<component :is="CATEGORY_ICONS[item.category]" :size="15" aria-hidden="true" />
							{{ categoryLabel(item.category) }}
						</span>
						<span class="trip-expenses__breakdown-track" aria-hidden="true">
							<span class="trip-expenses__breakdown-fill" :style="{ width: `${item.percent}%` }" />
						</span>
						<span class="trip-expenses__breakdown-amount">
							{{ formatMoney(item.amount, item.currency) }} ({{ item.percent }}%)
						</span>
					</li>
				</ul>
			</div>

			<ul v-if="totalCount > 0" class="trip-expenses__list">
				<li v-for="expense in expenses" :key="expense.id" class="trip-expenses__card">
					<div class="trip-expenses__card-top">
						<div class="trip-expenses__card-heading">
							<span class="trip-expenses__category">
								<component :is="CATEGORY_ICONS[expense.category]" :size="16" aria-hidden="true" />
								{{ categoryLabel(expense.category) }}
							</span>
							<strong class="trip-expenses__card-title">{{ expense.title }}</strong>
							<span v-if="expense.date" class="trip-expenses__date">{{ expense.date }}</span>
						</div>
						<div class="trip-expenses__card-right">
							<span class="trip-expenses__amount">{{ formatMoney(expense.amount, expense.currency) }}</span>
							<div v-if="!props.printing" class="trip-expenses__card-actions">
								<button
									type="button"
									class="trip-expenses__icon-btn"
									:aria-label="t('tripbook', 'Edit {title}', { title: expense.title })"
									@click="openEdit(expense)">
									<EditIcon :size="18" aria-hidden="true" />
								</button>
								<button
									type="button"
									class="trip-expenses__icon-btn"
									:aria-label="t('tripbook', 'Delete {title}', { title: expense.title })"
									@click="removeExpense(expense)">
									<DeleteIcon :size="18" aria-hidden="true" />
								</button>
							</div>
						</div>
					</div>

					<p v-if="expense.notes" class="trip-expenses__notes">
						{{ expense.notes }}
					</p>

					<ul v-if="expense.attachments.length > 0" class="trip-expenses__files">
						<li v-for="att in expense.attachments" :key="att.fileId">
							<a
								v-if="!att.missing"
								class="trip-expenses__file-link"
								:href="fileHref(att.fileId)"
								target="_blank"
								rel="noopener">
								<FileIcon :size="15" aria-hidden="true" />
								<span>{{ att.name }}</span>
							</a>
							<span v-else class="trip-expenses__file-missing">
								<FileIcon :size="15" aria-hidden="true" />
								<span>{{ t('tripbook', 'File no longer in Files') }}</span>
							</span>
						</li>
					</ul>
				</li>
			</ul>
			<p v-else-if="loaded && !hasBudget && !editingBudget && !props.printing" class="trip-expenses__empty">
				{{ t('tripbook', 'No expenses yet. Set a trip budget or log lodging, meals, transport and attach receipts from Nextcloud Files.') }}
			</p>
		</div>

		<ExpenseDialog
			v-if="dialogOpen"
			v-model:open="dialogOpen"
			:expense="editing"
			:defaultDate="props.defaultDate"
			:defaultCurrency="defaultExpenseCurrency"
			:saving="saving"
			@save="saveExpense" />
	</section>
</template>

<style scoped lang="scss">
.trip-expenses {
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large);
	background: var(--color-main-background);

	&__header {
		display: flex;
		flex-wrap: wrap;
		align-items: center;
		gap: calc(var(--default-grid-baseline) * 2);
		padding: calc(var(--default-grid-baseline) * 2) calc(var(--default-grid-baseline) * 3);
	}

	&__toggle {
		display: inline-flex;
		align-items: center;
		gap: calc(var(--default-grid-baseline) * 1.5);
		padding: 0;
		border: none;
		background: none;
		color: var(--color-main-text);
		font: inherit;
		font-weight: 600;
		cursor: pointer;

		&:focus-visible {
			outline: 2px solid var(--color-main-text);
			outline-offset: 2px;
			border-radius: var(--border-radius);
		}
	}

	&__summary-pill {
		padding: 2px 10px;
		border-radius: var(--border-radius-pill);
		background: var(--color-background-dark);
		color: var(--color-text-maxcontrast);
		font-size: var(--font-size-small);
		font-variant-numeric: tabular-nums;
	}

	&__header-actions {
		display: flex;
		flex-wrap: wrap;
		align-items: center;
		gap: var(--default-grid-baseline);
		margin-inline-start: auto;
	}

	&__body {
		display: flex;
		flex-direction: column;
		gap: calc(var(--default-grid-baseline) * 3);
		padding: 0 calc(var(--default-grid-baseline) * 3) calc(var(--default-grid-baseline) * 3);
	}

	&__budget-form {
		display: flex;
		flex-wrap: wrap;
		align-items: flex-end;
		gap: calc(var(--default-grid-baseline) * 2);
		padding: calc(var(--default-grid-baseline) * 2.5);
		border: 1px solid var(--color-border);
		border-radius: var(--border-radius-large);
		background: var(--color-background-hover);
	}

	&__budget-field {
		display: flex;
		flex: 1 1 150px;
		flex-direction: column;
		gap: 4px;

		&--currency {
			flex: 0 1 96px;
		}
	}

	&__field-label {
		font-size: var(--font-size-small);
		font-weight: 600;
		color: var(--color-main-text);
	}

	&__input {
		height: 36px;
		padding: 0 calc(var(--default-grid-baseline) * 1.5);
		border: 1px solid var(--color-border-dark);
		border-radius: var(--border-radius-large);
		background: var(--color-main-background);
		color: var(--color-main-text);
		font: inherit;

		&--currency {
			text-transform: uppercase;
		}
	}

	&__budget-actions {
		display: flex;
		flex-wrap: wrap;
		gap: var(--default-grid-baseline);
	}

	&__overview {
		display: flex;
		flex-direction: column;
		gap: calc(var(--default-grid-baseline) * 2);
		padding: calc(var(--default-grid-baseline) * 2.5);
		border: 1px solid var(--color-border);
		border-radius: var(--border-radius-large);
		background: var(--color-background-hover);
	}

	&__budget-box {
		display: flex;
		flex-direction: column;
		gap: calc(var(--default-grid-baseline) * 1.5);
	}

	&__budget-numbers,
	&__totals-row {
		display: flex;
		flex-wrap: wrap;
		align-items: baseline;
		gap: calc(var(--default-grid-baseline) * 2);
		font-variant-numeric: tabular-nums;
	}

	&__budget-pct,
	&__daily,
	&__other-currencies {
		color: var(--color-text-maxcontrast);
		font-size: var(--font-size-small);
	}

	&__budget-status {
		font-size: var(--font-size-small);
		font-weight: 600;

		&--ok {
			color: var(--color-success-text, var(--color-text-maxcontrast));
		}

		&--warning {
			color: var(--color-warning-text, var(--color-warning));
		}

		&--over {
			color: var(--color-error);
		}
	}

	&__daily {
		margin-inline-start: auto;
	}

	&__progress {
		height: 8px;
		overflow: hidden;
		border-radius: var(--border-radius-pill);
		background: var(--color-background-dark);
	}

	&__progress-bar {
		height: 100%;
		border-radius: var(--border-radius-pill);
		transition: width 0.2s ease;

		&--ok {
			background: var(--color-primary-element);
		}

		&--warning {
			background: var(--color-warning);
		}

		&--over {
			background: var(--color-error);
		}
	}

	&__other-currencies {
		margin: 0;
	}

	&__totals-value {
		font-weight: 600;
	}

	&__breakdown {
		display: flex;
		flex-direction: column;
		gap: var(--default-grid-baseline);
		margin: 0;
		padding: 0;
		list-style: none;
	}

	&__breakdown-row {
		display: grid;
		grid-template-columns: minmax(110px, auto) 1fr auto;
		align-items: center;
		gap: calc(var(--default-grid-baseline) * 2);
		font-size: var(--font-size-small);
	}

	&__breakdown-label {
		display: inline-flex;
		align-items: center;
		gap: 6px;
		color: var(--color-main-text);
	}

	&__breakdown-track {
		display: block;
		height: 6px;
		overflow: hidden;
		border-radius: var(--border-radius-pill);
		background: var(--color-background-dark);
	}

	&__breakdown-fill {
		display: block;
		height: 100%;
		border-radius: var(--border-radius-pill);
		background: var(--color-primary-element);
	}

	&__breakdown-amount {
		color: var(--color-text-maxcontrast);
		font-variant-numeric: tabular-nums;
		white-space: nowrap;
	}

	&__list {
		display: flex;
		flex-direction: column;
		gap: calc(var(--default-grid-baseline) * 1.5);
		margin: 0;
		padding: 0;
		list-style: none;
	}

	&__card {
		display: flex;
		flex-direction: column;
		gap: var(--default-grid-baseline);
		padding: calc(var(--default-grid-baseline) * 2);
		border: 1px solid var(--color-border);
		border-radius: var(--border-radius-large);
		background: var(--color-background-hover);
	}

	&__card-top {
		display: flex;
		flex-wrap: wrap;
		align-items: center;
		justify-content: space-between;
		gap: calc(var(--default-grid-baseline) * 2);
	}

	&__card-heading {
		display: flex;
		flex-wrap: wrap;
		align-items: center;
		gap: calc(var(--default-grid-baseline) * 1.5);
		min-width: 0;
	}

	&__category {
		display: inline-flex;
		align-items: center;
		gap: 4px;
		padding: 2px 8px;
		border-radius: var(--border-radius-pill);
		background: var(--color-primary-element-light);
		color: var(--color-primary-element-light-text);
		font-size: var(--font-size-small);
		font-weight: 600;
	}

	&__card-title {
		overflow-wrap: anywhere;
	}

	&__date {
		color: var(--color-text-maxcontrast);
		font-size: var(--font-size-small);
		font-variant-numeric: tabular-nums;
	}

	&__card-right {
		display: flex;
		align-items: center;
		gap: calc(var(--default-grid-baseline) * 1.5);
		margin-inline-start: auto;
	}

	&__amount {
		font-weight: 700;
		font-variant-numeric: tabular-nums;
		white-space: nowrap;
	}

	&__card-actions {
		display: flex;
		align-items: center;
		gap: 4px;
	}

	&__icon-btn {
		display: inline-flex;
		align-items: center;
		justify-content: center;
		width: 32px;
		height: 32px;
		padding: 0;
		border: none;
		border-radius: var(--border-radius-pill);
		background: transparent;
		color: var(--color-text-maxcontrast);
		cursor: pointer;

		&:hover {
			background: var(--color-background-dark);
			color: var(--color-main-text);
		}
	}

	&__notes {
		margin: 0;
		white-space: pre-wrap;
		font-size: var(--font-size-small);
		color: var(--color-text-maxcontrast);
		overflow-wrap: anywhere;
	}

	&__files {
		display: flex;
		flex-wrap: wrap;
		gap: var(--default-grid-baseline);
		margin: 0;
		padding: 0;
		list-style: none;
	}

	&__file-link,
	&__file-missing {
		display: inline-flex;
		align-items: center;
		gap: 6px;
		padding: 4px 10px;
		border: 1px solid var(--color-border-dark);
		border-radius: var(--border-radius-pill);
		background: var(--color-main-background);
		font-size: var(--font-size-small);
		text-decoration: none;
	}

	&__file-link {
		color: var(--color-main-text);

		&:hover {
			background: var(--color-background-dark);
		}
	}

	&__file-missing {
		color: var(--color-text-maxcontrast);
		border-style: dashed;
	}

	&__empty {
		margin: 0;
		color: var(--color-text-maxcontrast);
		font-size: var(--font-size-small);
	}
}
</style>
