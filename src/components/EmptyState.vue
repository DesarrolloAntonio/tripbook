<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import { t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import MapMarkerIcon from 'vue-material-design-icons/MapMarkerOutline.vue'
import PlusIcon from 'vue-material-design-icons/Plus.vue'
import { RouteName } from '../routeNames.ts'

defineProps<{
	/** Places exist but the filters hide them all. */
	filtered: boolean
}>()

defineEmits<{
	clearFilters: []
}>()
</script>

<template>
	<NcEmptyContent
		:name="filtered ? t('tripbook', 'No places match your filters') : t('tripbook', 'No places yet')"
		:description="filtered ? t('tripbook', 'Try other filters or clear them.') : t('tripbook', 'Add the first place you want to visit.')">
		<template #icon>
			<MapMarkerIcon />
		</template>
		<template #action>
			<NcButton v-if="filtered" @click="$emit('clearFilters')">
				{{ t('tripbook', 'Clear filters') }}
			</NcButton>
			<NcButton v-else variant="primary" :to="{ name: RouteName.NewPlace }">
				<template #icon>
					<PlusIcon />
				</template>
				{{ t('tripbook', 'New place') }}
			</NcButton>
		</template>
	</NcEmptyContent>
</template>
