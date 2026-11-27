<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { Place } from '../api/types.ts'

import { t } from '@nextcloud/l10n'
import { toRef } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import MapOutlineIcon from 'vue-material-design-icons/MapOutline.vue'
import OpenInNewIcon from 'vue-material-design-icons/OpenInNew.vue'
import { useLocatedPlace } from '../composables/useLocatedPlace.ts'
import { usePlaceNavigation } from '../composables/usePlaceNavigation.ts'
import { ICON_SIZE } from '../models/ui.ts'

const props = defineProps<{
	place: Place
}>()

const { showOnMap } = usePlaceNavigation()

const located = useLocatedPlace(toRef(props, 'place'))
</script>

<template>
	<div class="place-buttons">
		<NcButton
			v-if="place.link"
			variant="primary"
			:href="place.link"
			target="_blank"
			rel="noopener noreferrer">
			<template #icon>
				<OpenInNewIcon :size="ICON_SIZE" />
			</template>
			{{ t('tripbook', 'Website') }}
		</NcButton>
		<NcButton v-if="located" variant="secondary" @click="showOnMap(located)">
			<template #icon>
				<MapOutlineIcon :size="ICON_SIZE" />
			</template>
			{{ t('tripbook', 'Show on map') }}
		</NcButton>
	</div>
</template>

<style scoped lang="scss">
.place-buttons {
	display: flex;
	flex-wrap: wrap;
	gap: var(--default-grid-baseline);
}
</style>
