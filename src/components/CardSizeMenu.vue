<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import { t } from '@nextcloud/l10n'
import NcActionCaption from '@nextcloud/vue/components/NcActionCaption'
import NcActionRadio from '@nextcloud/vue/components/NcActionRadio'
import NcActions from '@nextcloud/vue/components/NcActions'
import CardSizeIcon from 'vue-material-design-icons/ViewGridOutline.vue'
import { useCardSize } from '../composables/useCardSize.ts'
import { CARD_SIZES, cardSizeLabel } from '../models/cardSize.ts'
import { ICON_SIZE } from '../models/ui.ts'

const { size, setSize } = useCardSize()
</script>

<template>
	<NcActions :ariaLabel="t('tripbook', 'Card size')" variant="tertiary">
		<template #icon>
			<CardSizeIcon :size="ICON_SIZE" />
		</template>
		<NcActionCaption :name="t('tripbook', 'Card size')" />
		<NcActionRadio
			v-for="choice in CARD_SIZES"
			:key="choice"
			name="tripbook-card-size"
			:value="choice"
			:modelValue="size"
			@update:modelValue="setSize(choice)">
			{{ cardSizeLabel(choice) }}
		</NcActionRadio>
	</NcActions>
</template>
