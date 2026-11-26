<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import { t } from '@nextcloud/l10n'
import NcAppContent from '@nextcloud/vue/components/NcAppContent'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import MapIcon from 'vue-material-design-icons/MapOutline.vue'
import { useRoutePlaceQuery } from '../composables/useRoutePlaceQuery.ts'

useRoutePlaceQuery()
</script>

<template>
	<NcAppContent :pageHeading="t('tripbook', 'Map')">
		<NcEmptyContent :name="t('tripbook', 'Map')">
			<template #icon>
				<MapIcon />
			</template>
		</NcEmptyContent>
	</NcAppContent>
</template>
