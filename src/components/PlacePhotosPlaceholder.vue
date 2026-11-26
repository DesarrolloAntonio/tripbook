<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<!-- Stands in for the photos tab until the photo gallery replaces it. -->
<script setup lang="ts">
import { t } from '@nextcloud/l10n'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import ImageMultipleIcon from 'vue-material-design-icons/ImageMultipleOutline.vue'
</script>

<template>
	<NcEmptyContent :name="t('tripbook', 'Photos are coming soon')">
		<template #icon>
			<ImageMultipleIcon />
		</template>
	</NcEmptyContent>
</template>
