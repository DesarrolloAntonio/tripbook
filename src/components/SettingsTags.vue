<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { TagCount } from '../api/types.ts'
import type { SimilarTags } from '../models/tags.ts'

import { n, t } from '@nextcloud/l10n'
import { computed, ref, useTemplateRef } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import DeleteIcon from 'vue-material-design-icons/DeleteOutline.vue'
import PencilIcon from 'vue-material-design-icons/PencilOutline.vue'
import { useTagEditing } from '../composables/useTagEditing.ts'
import { sameTag, similarTags } from '../models/tags.ts'
import { ICON_SIZE } from '../models/ui.ts'
import { useTagsStore } from '../stores/tags.ts'

const tags = useTagsStore()
const { rename, remove } = useTagEditing()

const filter = ref('')
const filterField = useTemplateRef<InstanceType<typeof NcTextField>>('filterField')

/**
 * Before a change that takes away the focused button (or form): focus would fall out of the
 * dialog, which then puts it back on its first field, scrolled to the top.
 */
function keepFocus(): void {
	filterField.value?.focus({ preventScroll: true })
}
const visible = computed(() => {
	const wanted = filter.value.trim().toLowerCase()
	return wanted === '' ? tags.items : tags.items.filter((item) => item.tag.toLowerCase().includes(wanted))
})
const similar = computed(() => similarTags(tags.items))

const editing = ref<string | null>(null)
const draft = ref('')
/** The other tag the draft names: saving merges into it. */
const mergeTarget = computed(() => tags.items.find((item) => item.tag !== editing.value && sameTag(item.tag, draft.value.trim())))

const removing = ref<TagCount | null>(null)

function startRename(tag: string): void {
	editing.value = tag
	draft.value = tag
}

async function saveRename(): Promise<void> {
	keepFocus()
	const tag = editing.value
	editing.value = null
	if (tag !== null) {
		await rename(tag, draft.value)
	}
}

/** One rename after the other: each reloads the tags the next one is shown with. */
async function merge({ main, others }: SimilarTags): Promise<void> {
	keepFocus()
	for (const other of others) {
		await rename(other.tag, main.tag)
	}
}

async function removeConfirmed(): Promise<void> {
	const tag = removing.value?.tag
	if (tag !== undefined) {
		await remove(tag)
		keepFocus()
	}
}

const removeButtons = [
	{ label: t('tripbook', 'Cancel'), variant: 'tertiary' as const },
	{ label: t('tripbook', 'Remove'), variant: 'error' as const, callback: () => removeConfirmed() },
]
</script>

<template>
	<div class="settings-tags">
		<p class="settings-tags__hint">
			{{ t('tripbook', 'Changes apply to every place with the tag. Rename a tag to the name of another one to merge them.') }}
		</p>

		<section v-if="similar.length > 0" class="settings-tags__similar">
			<p class="settings-tags__similar-title">
				{{ t('tripbook', 'Written alike') }}
			</p>
			<ul>
				<li v-for="group in similar" :key="group.main.tag">
					<span>{{ [group.main, ...group.others].map((item) => item.tag).join(' · ') }}</span>
					<NcButton variant="secondary" @click="merge(group)">
						{{ t('tripbook', 'Merge into “{tag}”', { tag: group.main.tag }) }}
					</NcButton>
				</li>
			</ul>
		</section>

		<NcTextField ref="filterField" v-model="filter" :label="t('tripbook', 'Find a tag')" />
		<p v-if="tags.items.length === 0" class="settings-tags__hint">
			{{ t('tripbook', 'No tags yet') }}
		</p>
		<ul class="settings-tags__list">
			<li v-for="item in visible" :key="item.tag">
				<form
					v-if="editing === item.tag"
					class="settings-tags__edit"
					@submit.prevent="saveRename"
					@keydown.esc="editing = null">
					<NcTextField
						v-model="draft"
						:label="t('tripbook', 'New name')"
						:helperText="mergeTarget ? n('tripbook', 'Merges with “{tag}” (%n place)', 'Merges with “{tag}” (%n places)', mergeTarget.count, { tag: mergeTarget.tag }) : ''" />
					<NcButton type="submit" variant="primary">
						{{ mergeTarget ? t('tripbook', 'Merge') : t('tripbook', 'Save') }}
					</NcButton>
					<NcButton variant="tertiary" @click="editing = null">
						{{ t('tripbook', 'Cancel') }}
					</NcButton>
				</form>
				<template v-else>
					<span class="settings-tags__name">{{ item.tag }}</span>
					<span class="settings-tags__count">{{ n('tripbook', '%n place', '%n places', item.count) }}</span>
					<NcButton variant="tertiary" :aria-label="t('tripbook', 'Rename “{tag}”', { tag: item.tag })" @click="startRename(item.tag)">
						<template #icon>
							<PencilIcon :size="ICON_SIZE" />
						</template>
					</NcButton>
					<NcButton variant="tertiary" :aria-label="t('tripbook', 'Remove “{tag}”', { tag: item.tag })" @click="removing = item">
						<template #icon>
							<DeleteIcon :size="ICON_SIZE" />
						</template>
					</NcButton>
				</template>
			</li>
		</ul>

		<NcDialog
			:open="removing !== null"
			:name="t('tripbook', 'Remove tag')"
			:message="removing ? n('tripbook', 'Remove “{tag}” from %n place?', 'Remove “{tag}” from %n places?', removing.count, { tag: removing.tag }) : ''"
			:buttons="removeButtons"
			@update:open="removing = null" />
	</div>
</template>

<style scoped lang="scss">
$space: calc(var(--default-grid-baseline) * 2);

.settings-tags {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 3);

	&__hint {
		margin: 0;
		color: var(--color-text-maxcontrast);
	}

	ul {
		margin: 0;
		padding: 0;
		list-style: none;
	}

	li {
		display: flex;
		flex-wrap: wrap;
		align-items: center;
		gap: $space;
		min-height: var(--default-clickable-area);
	}

	&__similar {
		padding: $space calc(var(--default-grid-baseline) * 3);
		border-radius: var(--border-radius-large);
		background-color: var(--color-background-hover);

		&-title {
			margin: 0 0 $space;
			font-weight: bold;
		}

		span {
			flex: 1;
		}
	}

	&__name {
		flex: 1;
		overflow-wrap: anywhere;
	}

	&__count {
		color: var(--color-text-maxcontrast);
	}

	&__edit {
		display: flex;
		flex: 1;
		align-items: flex-start;
		gap: $space;
	}
}
</style>
