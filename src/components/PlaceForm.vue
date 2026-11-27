<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { Upload } from '../composables/usePhotoUpload.ts'
import type { PlaceDraft } from '../models/placeDraft.ts'
import type { FieldErrors } from '../models/placeFieldErrors.ts'

import { t } from '@nextcloud/l10n'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import DescriptionField from './DescriptionField.vue'
import LocationPicker from './LocationPicker.vue'
import PendingPhotos from './PendingPhotos.vue'
import PlaceFormOrganizing from './PlaceFormOrganizing.vue'
import { locationPatch } from '../models/placeDraft.ts'

const collectionIds = defineModel<string[]>('collectionIds', { required: true })

const props = defineProps<{
	draft: PlaceDraft
	errors: FieldErrors
	/** False when the place's collections could not be loaded. */
	collectionsEditable: boolean
	pendingPhotos: File[]
	uploads: Upload[]
}>()

const emit = defineEmits<{
	change: [patch: Partial<PlaceDraft>]
	addPhotos: [files: File[]]
}>()

/** The text fields that edit a draft string as they are. */
const LINK_FIELDS = [
	{ field: 'link', label: () => t('tripbook', 'Website') },
	{ field: 'sourceUrl', label: () => t('tripbook', 'Source (e.g. the video or article you found it in)') },
] as const
</script>

<template>
	<div class="place-form">
		<LocationPicker
			:latitude="draft.latitude"
			:longitude="draft.longitude"
			:error="errors.location"
			@choose="emit('change', locationPatch(props.draft, $event))"
			@pick="emit('change', { latitude: $event.lat, longitude: $event.lon })"
			@clear="emit('change', { latitude: null, longitude: null })" />
		<NcTextField
			:modelValue="draft.name"
			:label="t('tripbook', 'Name')"
			required
			:error="Boolean(errors.name)"
			:helperText="errors.name"
			@update:modelValue="emit('change', { name: String($event) })" />
		<NcTextField
			:modelValue="draft.locationText"
			:label="t('tripbook', 'Address or area')"
			:error="Boolean(errors.locationText)"
			:helperText="errors.locationText"
			@update:modelValue="emit('change', { locationText: String($event) })" />
		<PlaceFormOrganizing
			v-model:collectionIds="collectionIds"
			:draft="draft"
			:errors="errors"
			:collectionsEditable="collectionsEditable"
			@change="emit('change', $event)" />
		<NcTextField
			v-for="{ field, label } in LINK_FIELDS"
			:key="field"
			:modelValue="draft[field]"
			type="url"
			:label="label()"
			:error="Boolean(errors[field])"
			:helperText="errors[field]"
			@update:modelValue="emit('change', { [field]: String($event) })" />
		<DescriptionField
			:modelValue="draft.description"
			:error="errors.description"
			@update:modelValue="emit('change', { description: $event })" />
		<PendingPhotos :pending="pendingPhotos" :uploads="uploads" @add="emit('addPhotos', $event)" />
	</div>
</template>

<style scoped lang="scss">
.place-form {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 4);
}
</style>
