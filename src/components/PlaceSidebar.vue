<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import { t } from '@nextcloud/l10n'
import { computed, ref, toRef } from 'vue'
import NcActionButton from '@nextcloud/vue/components/NcActionButton'
import NcActionLink from '@nextcloud/vue/components/NcActionLink'
import NcAppSidebar from '@nextcloud/vue/components/NcAppSidebar'
import NcAppSidebarTab from '@nextcloud/vue/components/NcAppSidebarTab'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import DeleteIcon from 'vue-material-design-icons/DeleteOutline.vue'
import MapMarkerIcon from 'vue-material-design-icons/MapMarkerOutline.vue'
import PencilIcon from 'vue-material-design-icons/PencilOutline.vue'
import DeletePlaceDialog from './DeletePlaceDialog.vue'
import PhotosTab from './PhotosTab.vue'
import PlaceDetails from './PlaceDetails.vue'
import RatingInput from './RatingInput.vue'
import { photoPreviewUrl } from '../api/photos.ts'
import { usePlaceNavigation } from '../composables/usePlaceNavigation.ts'
import { usePlaceSidebar } from '../composables/usePlaceSidebar.ts'
import { categoryPlural } from '../models/place.ts'
import { googleMapsUrl, openStreetMapUrl } from '../utils/mapLinks.ts'
import { hasCoordinates } from '../utils/placeGeoJson.ts'

const props = defineProps<{
	placeId: string
}>()

const COVER_SIZE = 1024

const { place, travel, close, save, remove } = usePlaceSidebar(toRef(props, 'placeId'))
const { editPlace } = usePlaceNavigation()

const activeTab = ref('details')
const confirmingDelete = ref(false)

const coverUrl = computed(() => place.value?.coverPhotoId ? photoPreviewUrl(place.value.coverPhotoId, COVER_SIZE, COVER_SIZE) : '')
const isVisited = computed(() => place.value?.status === 'visited')
const located = computed(() => place.value !== undefined && hasCoordinates(place.value) ? place.value : undefined)
</script>

<template>
	<NcAppSidebar
		v-model:active="activeTab"
		:name="place?.name ?? ''"
		:subname="place ? categoryPlural(place.category) : ''"
		:background="coverUrl"
		:loading="place === undefined"
		@close="close">
		<template v-if="place" #description>
			<div class="place-sidebar__quick-edit">
				<NcCheckboxRadioSwitch
					type="switch"
					:modelValue="isVisited"
					@update:modelValue="save({ status: $event ? 'visited' : 'planned' })">
					{{ t('tripbook', 'Visited') }}
				</NcCheckboxRadioSwitch>
				<RatingInput :rating="place.rating" @update:rating="save({ rating: $event })" />
			</div>
		</template>
		<template v-if="place" #secondary-actions>
			<NcActionButton @click="editPlace(place.id)">
				<template #icon>
					<PencilIcon :size="20" />
				</template>
				{{ t('tripbook', 'Edit') }}
			</NcActionButton>
			<template v-if="located">
				<NcActionLink :href="openStreetMapUrl(located.latitude, located.longitude)" target="_blank">
					<template #icon>
						<MapMarkerIcon :size="20" />
					</template>
					{{ t('tripbook', 'Open in OpenStreetMap') }}
				</NcActionLink>
				<NcActionLink :href="googleMapsUrl(located.latitude, located.longitude)" target="_blank">
					<template #icon>
						<MapMarkerIcon :size="20" />
					</template>
					{{ t('tripbook', 'Open in Google Maps') }}
				</NcActionLink>
			</template>
			<NcActionButton @click="confirmingDelete = true">
				<template #icon>
					<DeleteIcon :size="20" />
				</template>
				{{ t('tripbook', 'Delete') }}
			</NcActionButton>
		</template>
		<NcAppSidebarTab id="details" :name="t('tripbook', 'Details')" :order="1">
			<PlaceDetails v-if="place" :place="place" :travel="travel" />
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
.place-sidebar__quick-edit {
	display: flex;
	flex-direction: column;
	gap: var(--default-grid-baseline);
	padding: 0 calc(var(--default-grid-baseline) * 3);
}
</style>
