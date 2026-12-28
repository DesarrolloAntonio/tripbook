<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { ChecklistTemplate, ChecklistTemplateItem } from '../api/types.ts'

import { computed } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import DeleteIcon from 'vue-material-design-icons/TrashCanOutline.vue'
import { useEscapeToClose } from '../composables/useEscapeToClose.ts'
import { n, t } from '../l10n.ts'
import { builtInChecklistTemplates } from '../models/checklistTemplates.ts'
import { ICON_SIZE } from '../models/ui.ts'

const open = defineModel<boolean>('open', { required: true })

const props = defineProps<{
	templates: ChecklistTemplate[]
	applying?: boolean
}>()

const emit = defineEmits<{
	apply: [items: ChecklistTemplateItem[]]
	deleteTemplate: [id: string]
}>()

useEscapeToClose(open)

const starterTemplates = computed(() => builtInChecklistTemplates())

const buttons = computed(() => [
	{ label: t('tripbook', 'Close') },
])

function choose(items: ChecklistTemplateItem[]): void {
	emit('apply', items)
	open.value = false
}
</script>

<template>
	<NcDialog
		v-model:open="open"
		:name="t('tripbook', 'Checklist templates')"
		:buttons="buttons"
		contentClasses="checklist-templates-dialog">
		<div class="checklist-templates">
			<section class="checklist-templates__section">
				<h4>{{ t('tripbook', 'Starter templates') }}</h4>
				<ul class="checklist-templates__list">
					<li v-for="tpl in starterTemplates" :key="tpl.id" class="checklist-templates__row">
						<div class="checklist-templates__info">
							<span class="checklist-templates__name">{{ tpl.name }}</span>
							<span class="checklist-templates__meta">
								{{ n('tripbook', '%n item', '%n items', tpl.items.length) }}
							</span>
						</div>
						<NcButton
							size="small"
							:disabled="props.applying"
							@click="choose(tpl.items)">
							{{ t('tripbook', 'Apply') }}
						</NcButton>
					</li>
				</ul>
			</section>

			<section class="checklist-templates__section">
				<h4>{{ t('tripbook', 'My templates') }}</h4>
				<ul v-if="props.templates.length > 0" class="checklist-templates__list">
					<li v-for="tpl in props.templates" :key="tpl.id" class="checklist-templates__row">
						<div class="checklist-templates__info">
							<span class="checklist-templates__name">{{ tpl.name }}</span>
							<span class="checklist-templates__meta">
								{{ n('tripbook', '%n item', '%n items', tpl.items.length) }}
							</span>
						</div>
						<div class="checklist-templates__actions">
							<NcButton
								size="small"
								:disabled="props.applying"
								@click="choose(tpl.items)">
								{{ t('tripbook', 'Apply') }}
							</NcButton>
							<NcButton
								size="small"
								variant="tertiary"
								:aria-label="t('tripbook', 'Delete template {name}', { name: tpl.name })"
								@click="emit('deleteTemplate', tpl.id)">
								<template #icon>
									<DeleteIcon :size="ICON_SIZE" />
								</template>
							</NcButton>
						</div>
					</li>
				</ul>
				<p v-else class="checklist-templates__empty">
					{{ t('tripbook', 'No saved templates yet. Use “Save as template” on any trip checklist to reuse it.') }}
				</p>
			</section>
		</div>
	</NcDialog>
</template>

<style scoped lang="scss">
.checklist-templates {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 4);

	&__section {
		display: flex;
		flex-direction: column;
		gap: calc(var(--default-grid-baseline) * 2);

		h4 {
			margin: 0;
			font-size: var(--default-font-size);
			font-weight: 600;
			color: var(--color-text-maxcontrast);
		}
	}

	&__list {
		display: flex;
		flex-direction: column;
		gap: calc(var(--default-grid-baseline) * 1.5);
		margin: 0;
		padding: 0;
		list-style: none;
	}

	&__row {
		display: flex;
		align-items: center;
		justify-content: space-between;
		gap: calc(var(--default-grid-baseline) * 2);
		padding: calc(var(--default-grid-baseline) * 2);
		border: 1px solid var(--color-border);
		border-radius: var(--border-radius-large);
	}

	&__info {
		display: flex;
		flex-direction: column;
		min-width: 0;
	}

	&__name {
		font-weight: 600;
		overflow-wrap: anywhere;
	}

	&__meta {
		font-size: var(--font-size-small);
		color: var(--color-text-maxcontrast);
	}

	&__actions {
		display: flex;
		align-items: center;
		gap: var(--default-grid-baseline);
		flex-shrink: 0;
	}

	&__empty {
		margin: 0;
		font-size: var(--font-size-small);
		color: var(--color-text-maxcontrast);
	}
}
</style>
