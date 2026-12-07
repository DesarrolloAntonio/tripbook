<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import { ref, toRef } from 'vue'
import NcAppSidebar from '@nextcloud/vue/components/NcAppSidebar'
import NcAppSidebarTab from '@nextcloud/vue/components/NcAppSidebarTab'
import DeletePlaceDialog from './DeletePlaceDialog.vue'
import PhotosTab from './PhotosTab.vue'
import PlaceActionsMenu from './PlaceActionsMenu.vue'
import PlaceButtons from './PlaceButtons.vue'
import PlaceDetails from './PlaceDetails.vue'
import PlaceFacts from './PlaceFacts.vue'
import PlaceHero from './PlaceHero.vue'
import PlaceVisits from './PlaceVisits.vue'
import { usePlaceSidebar } from '../composables/usePlaceSidebar.ts'
import { t } from '../l10n.ts'

const props = defineProps<{
	placeId: string
}>()

const { place, travel, close, save, remove } = usePlaceSidebar(toRef(props, 'placeId'))

const activeTab = ref('details')
const confirmingDelete = ref(false)
</script>

<template>
	<!-- The hero replaces the header of the sidebar (`info`): it shows the name, the category and the actions itself. -->
	<NcAppSidebar
		v-model:active="activeTab"
		:name="place?.name ?? ''"
		:loading="place === undefined"
		@close="close">
		<template v-if="place" #info>
			<PlaceHero :place="place">
				<template #actions>
					<PlaceActionsMenu :place="place" @delete="confirmingDelete = true" />
				</template>
			</PlaceHero>
		</template>
		<template v-if="place" #description>
			<div class="place-sidebar__summary">
				<PlaceFacts
					:place="place"
					:travel="travel"
					@update:status="save({ status: $event })"
					@update:rating="save({ rating: $event })" />
				<PlaceVisits :placeId="place.id" />
				<PlaceButtons :place="place" />
			</div>
		</template>
		<NcAppSidebarTab id="details" :name="t('tripbook', 'Details')" :order="1">
			<PlaceDetails v-if="place" :place="place" />
		</NcAppSidebarTab>
		<NcAppSidebarTab id="photos" :name="t('tripbook', 'Photos')" :order="2">
			<PhotosTab
				v-if="place"
				:placeId="place.id"
				:coverPhotoId="place.coverPhotoId"
				@setCover="save({ coverPhotoId: $event })" />
		</NcAppSidebarTab>
	</NcAppSidebar>
	<DeletePlaceDialog
		v-if="place"
		v-model:open="confirmingDelete"
		:placeName="place.name"
		@confirm="remove" />
</template>

<style scoped lang="scss">
@use '../styles/cover.scss';

// The sidebar's own close button (not ours to change) lies over the cover: without a background it vanishes on a bright photo.
:deep(.app-sidebar__close) {
	@include cover.chip;
}

.place-sidebar__summary {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 3);
	padding: calc(var(--default-grid-baseline) * 3);
}
</style>
