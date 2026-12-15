<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, reactive, useId } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcModal from '@nextcloud/vue/components/NcModal'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import AutofillPanel from './AutofillPanel.vue'
import DiscardChangesDialog from './DiscardChangesDialog.vue'
import PlaceConflictDialog from './PlaceConflictDialog.vue'
import PlaceForm from './PlaceForm.vue'
import { usePlaceForm } from '../composables/usePlaceForm.ts'
import { t } from '../l10n.ts'
import { useSettingsStore } from '../stores/settings.ts'
import { useTagsStore } from '../stores/tags.ts'

const props = defineProps<{
	/** The place to edit; null creates a new one. */
	placeId: string | null
}>()

// The form keeps its place for its whole life: App.vue keys it by the place.
const form = usePlaceForm(props.placeId)
const { draft, errors, loading, saving, conflict, duplicates, collectionIds, collectionsEditable, pendingPhotos, uploads } = form
// Unwrapped, so that the template reads the refs as plain values.
const autofill = reactive(form.autofill)
const unsaved = reactive(form.unsaved)
const { config } = useSettingsStore()
const tags = useTagsStore()

const titleId = useId()
const title = computed(() => form.isNew ? t('tripbook', 'New place') : t('tripbook', 'Edit place'))
const submitLabel = computed(() => {
	if (!form.isNew) {
		return t('tripbook', 'Save')
	}
	return duplicates.value.length > 0 ? t('tripbook', 'Create anyway') : t('tripbook', 'Create')
})
const duplicateNames = computed(() => duplicates.value.map((place) => place.name).join(', '))

function onKeydown(event: KeyboardEvent): void {
	if (event.key !== 'Escape' || conflict.value !== null || unsaved.asking) {
		return
	}
	event.preventDefault()
	form.close()
}

onMounted(async () => {
	window.addEventListener('keydown', onKeydown)
	await Promise.all([form.load(), tags.reload()])
})

onBeforeUnmount(() => {
	window.removeEventListener('keydown', onKeydown)
})
</script>

<template>
	<NcModal :labelId="titleId" size="large" @close="form.close">
		<form class="place-form-modal" :aria-labelledby="titleId" @submit.prevent="form.submit">
			<h2 :id="titleId" class="place-form-modal__title">
				{{ title }}
			</h2>
			<NcLoadingIcon v-if="loading" :size="44" />
			<template v-else>
				<AutofillPanel
					v-if="form.isNew && config.autofillEnabled"
					:status="autofill.status"
					:filled="autofill.filled"
					:sources="autofill.sources"
					:aiAvailable="config.aiAvailable"
					:suggestions="autofill.photos.suggestions"
					:selected="autofill.photos.selected"
					@start="autofill.start"
					@keepWaiting="autofill.keepWaiting"
					@select="autofill.photos.select" />
				<PlaceForm
					v-model:collectionIds="collectionIds"
					:draft="draft"
					:errors="errors"
					:collectionsEditable="collectionsEditable"
					:pendingPhotos="pendingPhotos"
					:uploads="uploads"
					@change="form.change"
					@addPhotos="form.addPhotos" />
				<NcNoteCard v-if="duplicates.length > 0" type="warning" :heading="t('tripbook', 'This place may already be in your library')">
					<!-- The names are text, not part of the translated string, which would escape them twice. -->
					{{ t('tripbook', 'Similar places nearby:') }} {{ duplicateNames }}
				</NcNoteCard>
				<div class="place-form-modal__actions">
					<NcButton variant="tertiary" @click="form.close">
						{{ t('tripbook', 'Cancel') }}
					</NcButton>
					<NcButton type="submit" variant="primary" :disabled="saving || draft.name.trim() === ''">
						{{ submitLabel }}
					</NcButton>
				</div>
			</template>
		</form>
		<PlaceConflictDialog
			:open="conflict !== null"
			@reload="form.reloadConflict"
			@overwrite="form.overwriteConflict" />
		<DiscardChangesDialog
			:open="unsaved.asking"
			@keep="unsaved.keep"
			@discard="unsaved.discard" />
	</NcModal>
</template>

<style scoped lang="scss">
.place-form-modal {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 4);
	padding: calc(var(--default-grid-baseline) * 4);

	&__title {
		margin: 0;
	}

	&__actions {
		display: flex;
		justify-content: flex-end;
		gap: calc(var(--default-grid-baseline) * 2);
	}
}
</style>
