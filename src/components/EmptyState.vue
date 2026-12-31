<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import NcButton from '@nextcloud/vue/components/NcButton'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import FileImportIcon from 'vue-material-design-icons/FileImportOutline.vue'
import MapMarkerIcon from 'vue-material-design-icons/MapMarkerOutline.vue'
import PlusIcon from 'vue-material-design-icons/Plus.vue'
import { usePlaceNavigation } from '../composables/usePlaceNavigation.ts'
import { t } from '../l10n.ts'

defineProps<{
	/** Places exist but the filters hide them all. */
	filtered: boolean
}>()

defineEmits<{
	clearFilters: []
	import: []
}>()

const { newPlaceLocation } = usePlaceNavigation()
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
			<div v-else class="empty-state__actions">
				<NcButton variant="primary" :to="newPlaceLocation()">
					<template #icon>
						<PlusIcon />
					</template>
					{{ t('tripbook', 'New place') }}
				</NcButton>
				<NcButton variant="secondary" @click="$emit('import')">
					<template #icon>
						<FileImportIcon />
					</template>
					{{ t('tripbook', 'Import places') }}
				</NcButton>
			</div>
		</template>
	</NcEmptyContent>
</template>

<style scoped lang="scss">
.empty-state__actions {
	display: flex;
	flex-wrap: wrap;
	justify-content: center;
	gap: calc(var(--default-grid-baseline) * 2);
}
</style>
