<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { ChecklistItem, ChecklistTemplate, ChecklistTemplateItem } from '../api/types.ts'

import { computed, ref, watch } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import ChecklistIcon from 'vue-material-design-icons/CheckboxMarkedOutline.vue'
import CollapseIcon from 'vue-material-design-icons/ChevronDown.vue'
import ExpandIcon from 'vue-material-design-icons/ChevronRight.vue'
import TemplateIcon from 'vue-material-design-icons/ContentCopy.vue'
import SaveTemplateIcon from 'vue-material-design-icons/ContentSaveOutline.vue'
import PlusIcon from 'vue-material-design-icons/Plus.vue'
import DeleteIcon from 'vue-material-design-icons/TrashCanOutline.vue'
import ChecklistTemplateDialog from './ChecklistTemplateDialog.vue'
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
} from '../api/checklists.ts'
import { t } from '../l10n.ts'
import { checklistCategorySuggestions } from '../models/checklistTemplates.ts'
import { ICON_SIZE } from '../models/ui.ts'
import { reportError } from '../reportError.ts'

const props = defineProps<{
	tripId: string
	printing?: boolean
}>()

const items = ref<ChecklistItem[]>([])
const templates = ref<ChecklistTemplate[]>([])
const expanded = ref(false)
const loaded = ref(false)
const adding = ref(false)
const applying = ref(false)
const savingTemplate = ref(false)
const showTemplates = ref(false)
const showSaveTemplate = ref(false)

const newLabel = ref('')
const newCategory = ref('')
const newQuantity = ref('1')
const templateName = ref('')

const categoryListId = computed(() => `trip-checklist-categories-${props.tripId}`)
const categorySuggestions = computed(() => {
	const set = new Set<string>(checklistCategorySuggestions())
	for (const item of items.value) {
		if (item.category !== '') {
			set.add(item.category)
		}
	}
	return [...set]
})

const checkedCount = computed(() => items.value.filter((item) => item.checked).length)
const totalCount = computed(() => items.value.length)
const progressPercent = computed(() => totalCount.value === 0 ? 0 : Math.round((checkedCount.value / totalCount.value) * 100))

interface ChecklistGroup {
	name: string
	items: ChecklistItem[]
}

const groups = computed<ChecklistGroup[]>(() => {
	const map = new Map<string, ChecklistItem[]>()
	for (const item of items.value) {
		const list = map.get(item.category) ?? []
		list.push(item)
		map.set(item.category, list)
	}
	return [...map.entries()].map(([name, groupItems]) => ({ name, items: groupItems }))
})

const showGroupHeaders = computed(() => groups.value.length > 1 || (groups.value[0]?.name ?? '') !== '')

async function load(tripId: string): Promise<void> {
	loaded.value = false
	items.value = []
	try {
		const fetched = await listChecklist(tripId)
		if (tripId === props.tripId) {
			items.value = fetched
			loaded.value = true
		}
	} catch (error) {
		reportError(t('tripbook', 'Could not load the checklist'), error)
	}
}

watch(() => props.tripId, (id) => {
	expanded.value = false
	showSaveTemplate.value = false
	void load(id)
}, { immediate: true })

async function openTemplatesDialog(): Promise<void> {
	showTemplates.value = true
	try {
		templates.value = await listChecklistTemplates()
	} catch (error) {
		reportError(t('tripbook', 'Could not load checklist templates'), error)
	}
}

async function addItem(): Promise<void> {
	const label = newLabel.value.trim()
	if (label === '' || adding.value) {
		return
	}
	const parsedQty = Number.parseInt(newQuantity.value, 10)
	const quantity = Number.isNaN(parsedQty) ? 1 : Math.max(1, Math.min(999, parsedQty))
	adding.value = true
	try {
		const created = await createChecklistItem(props.tripId, {
			label,
			category: newCategory.value.trim(),
			quantity,
		})
		items.value = [...items.value, created]
		newLabel.value = ''
		newQuantity.value = '1'
	} catch (error) {
		reportError(t('tripbook', 'Could not add the checklist item'), error)
	} finally {
		adding.value = false
	}
}

async function toggleItem(item: ChecklistItem): Promise<void> {
	const nextChecked = !item.checked
	const previous = item.checked
	item.checked = nextChecked
	try {
		const updated = await updateChecklistItem(props.tripId, item.id, { checked: nextChecked })
		items.value = items.value.map((candidate) => candidate.id === item.id ? updated : candidate)
	} catch (error) {
		item.checked = previous
		reportError(t('tripbook', 'Could not update the checklist item'), error)
	}
}

async function removeItem(item: ChecklistItem): Promise<void> {
	try {
		await deleteChecklistItem(props.tripId, item.id)
		items.value = items.value.filter((candidate) => candidate.id !== item.id)
	} catch (error) {
		reportError(t('tripbook', 'Could not delete the checklist item'), error)
	}
}

async function applyTemplate(templateItems: ChecklistTemplateItem[]): Promise<void> {
	if (applying.value || templateItems.length === 0) {
		return
	}
	applying.value = true
	try {
		const result = await applyChecklistItems(props.tripId, templateItems)
		items.value = result.items
		expanded.value = true
	} catch (error) {
		reportError(t('tripbook', 'Could not apply the checklist template'), error)
	} finally {
		applying.value = false
	}
}

async function clearChecked(): Promise<void> {
	try {
		await clearCheckedItems(props.tripId)
		items.value = items.value.filter((item) => !item.checked)
	} catch (error) {
		reportError(t('tripbook', 'Could not clear checked items'), error)
	}
}

async function saveAsTemplate(): Promise<void> {
	const name = templateName.value.trim()
	if (name === '' || items.value.length === 0 || savingTemplate.value) {
		return
	}
	savingTemplate.value = true
	try {
		const payload: ChecklistTemplateItem[] = items.value.map((item) => ({
			category: item.category,
			label: item.label,
			quantity: item.quantity,
		}))
		const created = await createChecklistTemplate(name, payload)
		templates.value = [...templates.value, created]
		templateName.value = ''
		showSaveTemplate.value = false
	} catch (error) {
		reportError(t('tripbook', 'Could not save the checklist template'), error)
	} finally {
		savingTemplate.value = false
	}
}

async function removeTemplate(id: string): Promise<void> {
	try {
		await deleteChecklistTemplate(id)
		templates.value = templates.value.filter((tpl) => tpl.id !== id)
	} catch (error) {
		reportError(t('tripbook', 'Could not delete the checklist template'), error)
	}
}
</script>

<template>
	<section
		v-if="!props.printing || totalCount > 0"
		class="trip-checklist"
		:aria-label="t('tripbook', 'Checklist')">
		<div class="trip-checklist__header">
			<button
				type="button"
				class="trip-checklist__toggle"
				:aria-expanded="expanded || Boolean(props.printing)"
				@click="expanded = !expanded">
				<CollapseIcon v-if="expanded || props.printing" :size="ICON_SIZE" aria-hidden="true" />
				<ExpandIcon v-else :size="ICON_SIZE" aria-hidden="true" />
				<ChecklistIcon :size="ICON_SIZE" aria-hidden="true" />
				<span class="trip-checklist__title">{{ t('tripbook', 'Checklist') }}</span>
				<span v-if="totalCount > 0" class="trip-checklist__count">
					{{ checkedCount }} / {{ totalCount }}
				</span>
			</button>
			<div v-if="totalCount > 0" class="trip-checklist__progress" aria-hidden="true">
				<div class="trip-checklist__progress-bar" :style="{ width: `${progressPercent}%` }" />
			</div>
			<div v-if="!props.printing" class="trip-checklist__header-actions">
				<NcButton size="small" variant="tertiary" @click="openTemplatesDialog">
					<template #icon>
						<TemplateIcon :size="18" />
					</template>
					{{ t('tripbook', 'Templates') }}
				</NcButton>
			</div>
		</div>

		<div v-if="expanded || props.printing" class="trip-checklist__body">
			<form v-if="!props.printing" class="trip-checklist__form" @submit.prevent="addItem">
				<NcTextField
					v-model="newLabel"
					class="trip-checklist__input-label"
					:label="t('tripbook', 'Item')"
					:placeholder="t('tripbook', 'Add item…')"
					labelOutside />
				<div class="trip-checklist__input-category">
					<input
						v-model="newCategory"
						type="text"
						class="trip-checklist__category-field"
						:list="categoryListId"
						:placeholder="t('tripbook', 'Category (optional)')"
						:aria-label="t('tripbook', 'Category')">
					<datalist :id="categoryListId">
						<option v-for="cat in categorySuggestions" :key="cat" :value="cat" />
					</datalist>
				</div>
				<input
					v-model="newQuantity"
					type="number"
					min="1"
					max="999"
					class="trip-checklist__input-qty"
					:aria-label="t('tripbook', 'Quantity')">
				<NcButton
					type="submit"
					variant="primary"
					size="small"
					:disabled="adding || newLabel.trim() === ''">
					<template #icon>
						<PlusIcon :size="18" />
					</template>
					{{ t('tripbook', 'Add') }}
				</NcButton>
			</form>

			<div v-if="!props.printing && totalCount > 0" class="trip-checklist__toolbar">
				<NcButton
					size="small"
					variant="tertiary"
					@click="showSaveTemplate = !showSaveTemplate">
					<template #icon>
						<SaveTemplateIcon :size="18" />
					</template>
					{{ t('tripbook', 'Save as template') }}
				</NcButton>
				<NcButton
					v-if="checkedCount > 0"
					size="small"
					variant="tertiary"
					@click="clearChecked">
					{{ t('tripbook', 'Clear checked') }}
				</NcButton>
			</div>

			<form v-if="!props.printing && showSaveTemplate" class="trip-checklist__save-template" @submit.prevent="saveAsTemplate">
				<NcTextField
					v-model="templateName"
					:label="t('tripbook', 'Template name')"
					:placeholder="t('tripbook', 'For example: Beach holiday')"
					labelOutside />
				<NcButton
					type="submit"
					variant="primary"
					size="small"
					:disabled="savingTemplate || templateName.trim() === ''">
					{{ t('tripbook', 'Save') }}
				</NcButton>
			</form>

			<div v-if="totalCount > 0" class="trip-checklist__groups">
				<div v-for="group in groups" :key="group.name || '__general'" class="trip-checklist__group">
					<h4 v-if="showGroupHeaders" class="trip-checklist__group-title">
						{{ group.name || t('tripbook', 'General') }}
					</h4>
					<ul class="trip-checklist__items">
						<li
							v-for="item in group.items"
							:key="item.id"
							class="trip-checklist__item"
							:class="{ 'trip-checklist__item--checked': item.checked }">
							<label class="trip-checklist__check-label">
								<input
									type="checkbox"
									:checked="item.checked"
									:disabled="props.printing"
									@change="toggleItem(item)">
								<span class="trip-checklist__item-text">{{ item.label }}</span>
								<span v-if="item.quantity > 1" class="trip-checklist__qty">×{{ item.quantity }}</span>
							</label>
							<button
								v-if="!props.printing"
								type="button"
								class="trip-checklist__delete"
								:aria-label="t('tripbook', 'Delete {item}', { item: item.label })"
								@click="removeItem(item)">
								<DeleteIcon :size="18" aria-hidden="true" />
							</button>
						</li>
					</ul>
				</div>
			</div>
			<p v-else-if="loaded && !props.printing" class="trip-checklist__empty">
				{{ t('tripbook', 'No items yet. Add items above or apply a starter template.') }}
			</p>
		</div>

		<ChecklistTemplateDialog
			v-if="showTemplates"
			v-model:open="showTemplates"
			:templates="templates"
			:applying="applying"
			@apply="applyTemplate"
			@deleteTemplate="removeTemplate" />
	</section>
</template>

<style scoped lang="scss">
.trip-checklist {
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

	&__count {
		padding: 2px 8px;
		border-radius: var(--border-radius-pill);
		background: var(--color-background-dark);
		color: var(--color-text-maxcontrast);
		font-size: var(--font-size-small);
		font-variant-numeric: tabular-nums;
	}

	&__progress {
		flex: 1 1 80px;
		max-width: 180px;
		height: 6px;
		border-radius: var(--border-radius-pill);
		background: var(--color-background-dark);
		overflow: hidden;
	}

	&__progress-bar {
		height: 100%;
		border-radius: var(--border-radius-pill);
		background: var(--color-primary-element);
		transition: width 0.2s ease;
	}

	&__header-actions {
		margin-inline-start: auto;
	}

	&__body {
		display: flex;
		flex-direction: column;
		gap: calc(var(--default-grid-baseline) * 3);
		padding: 0 calc(var(--default-grid-baseline) * 3) calc(var(--default-grid-baseline) * 3);
	}

	&__form {
		display: flex;
		flex-wrap: wrap;
		align-items: flex-end;
		gap: calc(var(--default-grid-baseline) * 2);
	}

	&__input-label {
		flex: 2 1 180px;
	}

	&__input-category {
		flex: 1 1 140px;
	}

	&__category-field,
	&__input-qty {
		width: 100%;
		height: 44px;
		padding: 0 calc(var(--default-grid-baseline) * 2);
		border: 2px solid var(--color-border-dark);
		border-radius: var(--border-radius-large);
		background: var(--color-main-background);
		color: var(--color-main-text);
		font: inherit;
	}

	&__input-qty {
		width: 72px;
		text-align: center;
	}

	&__toolbar {
		display: flex;
		flex-wrap: wrap;
		gap: calc(var(--default-grid-baseline) * 2);
	}

	&__save-template {
		display: flex;
		flex-wrap: wrap;
		align-items: flex-end;
		gap: calc(var(--default-grid-baseline) * 2);
		padding: calc(var(--default-grid-baseline) * 2);
		border-radius: var(--border-radius-large);
		background: var(--color-background-hover);
	}

	&__groups {
		display: flex;
		flex-direction: column;
		gap: calc(var(--default-grid-baseline) * 3);
	}

	&__group-title {
		margin: 0 0 calc(var(--default-grid-baseline) * 1.5);
		color: var(--color-text-maxcontrast);
		font-size: var(--font-size-small);
		font-weight: 600;
		text-transform: uppercase;
		letter-spacing: 0.04em;
	}

	&__items {
		display: flex;
		flex-direction: column;
		gap: var(--default-grid-baseline);
		margin: 0;
		padding: 0;
		list-style: none;
	}

	&__item {
		display: flex;
		align-items: center;
		justify-content: space-between;
		gap: calc(var(--default-grid-baseline) * 2);
		padding: calc(var(--default-grid-baseline) * 1.25) calc(var(--default-grid-baseline) * 1.5);
		border-radius: var(--border-radius);

		&:hover {
			background: var(--color-background-hover);
		}

		&--checked .trip-checklist__item-text {
			text-decoration: line-through;
			color: var(--color-text-maxcontrast);
		}
	}

	&__check-label {
		display: flex;
		flex: 1;
		align-items: center;
		gap: calc(var(--default-grid-baseline) * 2);
		min-width: 0;
		cursor: pointer;
	}

	&__item-text {
		overflow-wrap: anywhere;
	}

	&__qty {
		padding: 1px 6px;
		border-radius: var(--border-radius-pill);
		background: var(--color-background-dark);
		color: var(--color-text-maxcontrast);
		font-size: var(--font-size-small);
		font-variant-numeric: tabular-nums;
	}

	&__delete {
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

	&__empty {
		margin: 0;
		color: var(--color-text-maxcontrast);
		font-size: var(--font-size-small);
	}
}
</style>
