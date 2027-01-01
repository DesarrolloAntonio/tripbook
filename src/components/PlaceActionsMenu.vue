<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { Place } from '../api/types.ts'

import { toRef } from 'vue'
import NcActionButton from '@nextcloud/vue/components/NcActionButton'
import NcActionLink from '@nextcloud/vue/components/NcActionLink'
import NcActions from '@nextcloud/vue/components/NcActions'
import DeleteIcon from 'vue-material-design-icons/DeleteOutline.vue'
import ExportIcon from 'vue-material-design-icons/FileDocumentOutline.vue'
import MapMarkerIcon from 'vue-material-design-icons/MapMarkerOutline.vue'
import PencilIcon from 'vue-material-design-icons/PencilOutline.vue'
import { useLocatedPlace } from '../composables/useLocatedPlace.ts'
import { usePlaceNavigation } from '../composables/usePlaceNavigation.ts'
import { t } from '../l10n.ts'
import { ICON_SIZE } from '../models/ui.ts'
import { googleMapsUrl, openStreetMapUrl } from '../utils/mapLinks.ts'

const props = defineProps<{
	place: Place
}>()

defineEmits<{
	export: []
	delete: []
}>()

const { editPlace } = usePlaceNavigation()

const located = useLocatedPlace(toRef(props, 'place'))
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
		<NcActionButton closeAfterClick @click="$emit('export')">
			<template #icon>
				<ExportIcon :size="ICON_SIZE" />
			</template>
			{{ t('tripbook', 'Export / PDF…') }}
		</NcActionButton>
		<NcActionButton @click="$emit('delete')">
			<template #icon>
				<DeleteIcon :size="ICON_SIZE" />
			</template>
			{{ t('tripbook', 'Delete') }}
		</NcActionButton>
	</NcActions>
</template>
