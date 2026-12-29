<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { BookingAttachment, ExpenseCategory, TripExpense, TripExpenseFields } from '../api/types.ts'

import { showError } from '@nextcloud/dialogs'
import { computed, ref, watch } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcTextArea from '@nextcloud/vue/components/NcTextArea'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import CloseIcon from 'vue-material-design-icons/Close.vue'
import FileIcon from 'vue-material-design-icons/FileDocumentOutline.vue'
import AttachIcon from 'vue-material-design-icons/Paperclip.vue'
import UploadIcon from 'vue-material-design-icons/UploadOutline.vue'
import CurrencyField from './CurrencyField.vue'
import { useEscapeToClose } from '../composables/useEscapeToClose.ts'
import { n, t } from '../l10n.ts'
import { reportError } from '../reportError.ts'
import { pickFiles } from '../utils/pickFiles.ts'

const open = defineModel<boolean>('open', { required: true })

const props = defineProps<{
	expense?: TripExpense | null
	defaultDate?: string | null
	defaultCurrency?: string | null
	saving?: boolean
}>()

const emit = defineEmits<{
	save: [fields: TripExpenseFields, pendingFiles: File[]]
}>()

useEscapeToClose(open)

interface AttachedChip {
	fileId: number
	name: string
	missing: boolean
}

const MAX_UPLOAD_BYTES = 25 * 1024 * 1024

const category = ref<ExpenseCategory>('food')
const title = ref('')
const amountInput = ref<string | number>('')
const currency = ref('EUR')
const date = ref('')
const notes = ref('')
const attachments = ref<AttachedChip[]>([])
const pendingFiles = ref<File[]>([])
const fileInput = ref<HTMLInputElement | null>(null)

const isEditing = computed(() => props.expense !== null && props.expense !== undefined)

const categoryOptions = computed<{ value: ExpenseCategory, label: string }[]>(() => [
	{ value: 'lodging', label: t('tripbook', 'Lodging') },
	{ value: 'transport', label: t('tripbook', 'Transport') },
	{ value: 'food', label: t('tripbook', 'Food & drink') },
	{ value: 'activity', label: t('tripbook', 'Activity') },
	{ value: 'shopping', label: t('tripbook', 'Shopping') },
	{ value: 'other', label: t('tripbook', 'Other') },
])

const parsedAmount = computed(() => {
	const raw = String(amountInput.value).trim().replace(',', '.')
	if (raw === '') {
		return null
	}
	const value = Number(raw)
	if (!Number.isFinite(value) || value <= 0) {
		return null
	}
	return Math.round(value * 100) / 100
})

const normalizedCurrency = computed(() => currency.value.trim().toUpperCase())
const validCurrency = computed(() => /^[A-Z]{3}$/.test(normalizedCurrency.value))
const valid = computed(() => title.value.trim() !== '' && parsedAmount.value !== null && validCurrency.value)

const buttons = computed(() => [
	{ label: t('tripbook', 'Cancel'), disabled: Boolean(props.saving) },
	{
		label: props.saving ? t('tripbook', 'Saving…') : (isEditing.value ? t('tripbook', 'Save') : t('tripbook', 'Add expense')),
		type: 'submit' as const,
		variant: 'primary' as const,
		disabled: !valid.value || Boolean(props.saving),
	},
])

function populate(expense: TripExpense | null | undefined): void {
	if (expense) {
		category.value = expense.category
		title.value = expense.title
		amountInput.value = expense.amount.toFixed(2)
		currency.value = expense.currency
		date.value = expense.date ?? ''
		notes.value = expense.notes ?? ''
		attachments.value = expense.attachments.map((att: BookingAttachment) => ({
			fileId: att.fileId,
			name: att.name,
			missing: att.missing,
		}))
		pendingFiles.value = []
	} else {
		category.value = 'food'
		title.value = ''
		amountInput.value = ''
		currency.value = props.defaultCurrency || 'EUR'
		date.value = props.defaultDate ?? ''
		notes.value = ''
		attachments.value = []
		pendingFiles.value = []
	}
}

watch(open, (isOpen) => {
	if (isOpen) {
		populate(props.expense)
	}
}, { immediate: true })

async function attachFromFiles(): Promise<void> {
	try {
		const picked = await pickFiles(t('tripbook', 'Attach receipts from Files'))
		if (picked.length === 0) {
			return
		}
		const existingIds = new Set(attachments.value.map((att) => att.fileId))
		for (const file of picked) {
			if (!existingIds.has(file.id)) {
				existingIds.add(file.id)
				attachments.value = [...attachments.value, { fileId: file.id, name: file.name, missing: false }]
			}
		}
	} catch (error) {
		reportError(t('tripbook', 'Could not pick files'), error)
	}
}

function removeAttachment(fileId: number): void {
	attachments.value = attachments.value.filter((att) => att.fileId !== fileId)
}

function chooseUploadFiles(): void {
	fileInput.value?.click()
}

function onUploadFilesSelected(event: Event): void {
	const input = event.target as HTMLInputElement
	const picked = input.files ? [...input.files] : []
	input.value = ''
	let tooLarge = 0
	const accepted: File[] = []
	for (const file of picked) {
		if (file.size > MAX_UPLOAD_BYTES) {
			tooLarge++
		} else {
			accepted.push(file)
		}
	}
	if (tooLarge > 0) {
		showError(n('tripbook', '%n file skipped (larger than 25 MB)', '%n files skipped (larger than 25 MB)', tooLarge))
	}
	if (accepted.length > 0) {
		pendingFiles.value = [...pendingFiles.value, ...accepted]
	}
}

function removePendingFile(index: number): void {
	pendingFiles.value = pendingFiles.value.filter((_, i) => i !== index)
}

function submit(): void {
	if (!valid.value || parsedAmount.value === null || props.saving) {
		return
	}
	emit('save', {
		category: category.value,
		title: title.value.trim(),
		amount: parsedAmount.value,
		currency: normalizedCurrency.value,
		date: date.value || null,
		notes: notes.value.trim() || null,
		fileIds: attachments.value.map((att) => att.fileId),
	}, [...pendingFiles.value])
}
</script>

<template>
	<NcDialog
		v-model:open="open"
		:name="isEditing ? t('tripbook', 'Edit expense') : t('tripbook', 'Add expense')"
		:buttons="buttons"
		isForm
		contentClasses="expense-dialog"
		@submit="submit">
		<div class="expense-form">
			<div class="expense-form__row">
				<label class="expense-form__field expense-form__field--category">
					<span class="expense-form__label">{{ t('tripbook', 'Category') }}</span>
					<select v-model="category" class="expense-form__select">
						<option v-for="opt in categoryOptions" :key="opt.value" :value="opt.value">
							{{ opt.label }}
						</option>
					</select>
				</label>
				<NcTextField
					v-model="title"
					class="expense-form__field expense-form__field--title"
					:label="t('tripbook', 'Title')"
					:placeholder="t('tripbook', 'For example: Dinner in Zermatt')"
					labelOutside
					required />
			</div>

			<div class="expense-form__row">
				<label class="expense-form__field expense-form__field--amount">
					<span class="expense-form__label">{{ t('tripbook', 'Amount') }}</span>
					<input
						v-model="amountInput"
						type="number"
						step="0.01"
						min="0.01"
						inputmode="decimal"
						class="expense-form__input"
						placeholder="0.00"
						required>
				</label>
				<div class="expense-form__field expense-form__field--currency">
					<span class="expense-form__label">{{ t('tripbook', 'Currency') }}</span>
					<CurrencyField v-model="currency" />
				</div>
				<label class="expense-form__field">
					<span class="expense-form__label">{{ t('tripbook', 'Date') }}</span>
					<input
						v-model="date"
						type="date"
						class="expense-form__input">
				</label>
			</div>

			<NcTextArea
				v-model="notes"
				:label="t('tripbook', 'Notes')"
				:placeholder="t('tripbook', 'Split details, payment method, tip…')"
				labelOutside />

			<div class="expense-form__attachments">
				<div class="expense-form__attachments-header">
					<span class="expense-form__label">{{ t('tripbook', 'Receipts (Nextcloud Files)') }}</span>
					<div class="expense-form__attachments-actions">
						<NcButton size="small" type="button" @click="chooseUploadFiles">
							<template #icon>
								<UploadIcon :size="18" />
							</template>
							{{ t('tripbook', 'Upload file') }}
						</NcButton>
						<NcButton size="small" type="button" @click="attachFromFiles">
							<template #icon>
								<AttachIcon :size="18" />
							</template>
							{{ t('tripbook', 'Attach from Files') }}
						</NcButton>
					</div>
					<input
						ref="fileInput"
						type="file"
						multiple
						class="expense-form__file-input"
						tabindex="-1"
						aria-hidden="true"
						@change="onUploadFilesSelected">
				</div>
				<ul v-if="attachments.length > 0 || pendingFiles.length > 0" class="expense-form__file-list">
					<li v-for="att in attachments" :key="att.fileId" class="expense-form__file-chip">
						<FileIcon :size="16" aria-hidden="true" />
						<span class="expense-form__file-name">
							{{ att.missing ? t('tripbook', 'Missing file (#{id})', { id: att.fileId }) : att.name }}
						</span>
						<button
							type="button"
							class="expense-form__file-remove"
							:aria-label="t('tripbook', 'Remove attachment')"
							@click="removeAttachment(att.fileId)">
							<CloseIcon :size="14" aria-hidden="true" />
						</button>
					</li>
					<li v-for="(file, index) in pendingFiles" :key="`pending-${index}-${file.name}`" class="expense-form__file-chip">
						<UploadIcon :size="16" aria-hidden="true" />
						<span class="expense-form__file-name">{{ file.name }}</span>
						<button
							type="button"
							class="expense-form__file-remove"
							:aria-label="t('tripbook', 'Remove attachment')"
							@click="removePendingFile(index)">
							<CloseIcon :size="14" aria-hidden="true" />
						</button>
					</li>
				</ul>
				<p v-else class="expense-form__hint">
					{{ t('tripbook', 'Upload a receipt or link files already stored in your Files without duplicating them.') }}
				</p>
			</div>
		</div>
	</NcDialog>
</template>

<style scoped lang="scss">
.expense-form {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 3);

	&__row {
		display: flex;
		flex-wrap: wrap;
		gap: calc(var(--default-grid-baseline) * 2);
	}

	&__field {
		display: flex;
		flex: 1 1 160px;
		flex-direction: column;
		gap: var(--default-grid-baseline);

		&--category {
			flex: 0 1 180px;
		}

		&--title {
			flex: 2 1 240px;
		}

		&--amount {
			flex: 1 1 140px;
		}

		&--currency {
			flex: 0 1 150px;
		}
	}

	&__label {
		font-size: var(--font-size-small);
		font-weight: 600;
		color: var(--color-main-text);
	}

	&__select,
	&__input {
		height: 44px;
		padding: 0 calc(var(--default-grid-baseline) * 2);
		border: 2px solid var(--color-border-dark);
		border-radius: var(--border-radius-large);
		background: var(--color-main-background);
		color: var(--color-main-text);
		font: inherit;
	}

	&__attachments {
		display: flex;
		flex-direction: column;
		gap: calc(var(--default-grid-baseline) * 1.5);
	}

	&__attachments-header {
		display: flex;
		flex-wrap: wrap;
		align-items: center;
		justify-content: space-between;
		gap: calc(var(--default-grid-baseline) * 2);
	}

	&__attachments-actions {
		display: flex;
		flex-wrap: wrap;
		gap: var(--default-grid-baseline);
	}

	&__file-input {
		display: none;
	}

	&__file-list {
		display: flex;
		flex-wrap: wrap;
		gap: var(--default-grid-baseline);
		margin: 0;
		padding: 0;
		list-style: none;
	}

	&__file-chip {
		display: inline-flex;
		align-items: center;
		gap: 6px;
		padding: 4px 10px;
		border: 1px solid var(--color-border-dark);
		border-radius: var(--border-radius-pill);
		background: var(--color-background-hover);
		font-size: var(--font-size-small);
	}

	&__file-name {
		max-width: 240px;
		overflow: hidden;
		text-overflow: ellipsis;
		white-space: nowrap;
	}

	&__file-remove {
		display: inline-flex;
		align-items: center;
		justify-content: center;
		width: 20px;
		height: 20px;
		padding: 0;
		border: none;
		border-radius: 50%;
		background: transparent;
		color: var(--color-text-maxcontrast);
		cursor: pointer;

		&:hover {
			background: var(--color-background-dark);
			color: var(--color-main-text);
		}
	}

	&__hint {
		margin: 0;
		color: var(--color-text-maxcontrast);
		font-size: var(--font-size-small);
	}
}
</style>
