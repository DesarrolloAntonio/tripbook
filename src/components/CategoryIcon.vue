<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { Category } from '../api/types.ts'

import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import { CATEGORY_ICON_PATHS } from '../utils/categoryIcons.ts'

defineProps<{
	category: Category
	size?: number
}>()
</script>

<template>
	<NcIconSvgWrapper :path="CATEGORY_ICON_PATHS[category]" :size="size ?? 20" inline />
</template>
