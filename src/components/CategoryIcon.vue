<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { CategoryLook } from '../models/category.ts'

import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import { lookCssColor } from '../models/category.ts'

defineProps<{
	look: CategoryLook
	size?: number
}>()
</script>

<template>
	<NcIconSvgWrapper
		:path="look.iconPath"
		:size="size ?? 20"
		:style="{ color: lookCssColor(look) }"
		inline />
</template>
