<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { Place } from '../api/types.ts'

import { t } from '@nextcloud/l10n'
import { computed } from 'vue'
import NcActionButton from '@nextcloud/vue/components/NcActionButton'
import NcActionLink from '@nextcloud/vue/components/NcActionLink'
import NcActions from '@nextcloud/vue/components/NcActions'
import DeleteIcon from 'vue-material-design-icons/DeleteOutline.vue'
import MapMarkerIcon from 'vue-material-design-icons/MapMarkerOutline.vue'
import PencilIcon from 'vue-material-design-icons/PencilOutline.vue'
import { usePlaceNavigation } from '../composables/usePlaceNavigation.ts'
import { ICON_SIZE } from '../models/ui.ts'
import { googleMapsUrl, openStreetMapUrl } from '../utils/mapLinks.ts'
import { hasCoordinates } from '../utils/placeGeoJson.ts'

const props = defineProps<{
	place: Place
}>()

defineEmits<{
	delete: []
}>()

const { editPlace } = usePlaceNavigation()

const located = computed(() => hasCoordinates(props.place) ? props.place : undefined)
</script>

<template>
	<NcActions>
		<NcActionButton @click="editPlace(place.id)">
			<template #icon>
				<PencilIcon :size="ICON_SIZE" />
			</template>
			{{ t('tripbook', 'Edit') }}
		</NcActionButton>
		<template v-if="located">
			<NcActionLink :href="openStreetMapUrl(located.latitude, located.longitude)" target="_blank">
				<template #icon>
					<MapMarkerIcon :size="ICON_SIZE" />
				</template>
				{{ t('tripbook', 'Open in OpenStreetMap') }}
			</NcActionLink>
			<NcActionLink :href="googleMapsUrl(located.latitude, located.longitude)" target="_blank">
				<template #icon>
					<MapMarkerIcon :size="ICON_SIZE" />
				</template>
				{{ t('tripbook', 'Open in Google Maps') }}
			</NcActionLink>
		</template>
		<NcActionButton @click="$emit('delete')">
			<template #icon>
				<DeleteIcon :size="ICON_SIZE" />
			</template>
			{{ t('tripbook', 'Delete') }}
		</NcActionButton>
	</NcActions>
</template>
