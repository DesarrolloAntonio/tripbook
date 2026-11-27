<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import { t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import HeartIcon from 'vue-material-design-icons/HeartOutline.vue'
import { ICON_SIZE } from '../models/ui.ts'

defineProps<{
	version: string
	repositoryUrl: string
	documentationUrl: string
	donationUrl: string | null
}>()
</script>

<template>
	<div class="settings-about">
		<p>{{ t('tripbook', 'Tripbook {version}', { version }) }}</p>
		<ul class="settings-about__links">
			<li>
				<a :href="repositoryUrl" target="_blank" rel="noopener noreferrer">{{ t('tripbook', 'Source code') }}</a>
			</li>
			<li>
				<a :href="documentationUrl" target="_blank" rel="noopener noreferrer">{{ t('tripbook', 'Documentation') }}</a>
			</li>
		</ul>
		<NcButton
			v-if="donationUrl !== null"
			:href="donationUrl"
			target="_blank"
			rel="noopener noreferrer"
			variant="secondary">
			<template #icon>
				<HeartIcon :size="ICON_SIZE" />
			</template>
			{{ t('tripbook', 'Donate') }}
		</NcButton>
	</div>
</template>

<style scoped lang="scss">
.settings-about {
	display: flex;
	flex-direction: column;
	align-items: flex-start;
	gap: calc(var(--default-grid-baseline) * 2);

	p,
	&__links {
		margin: 0;
	}

	&__links {
		padding-inline-start: calc(var(--default-grid-baseline) * 4);
	}
}
</style>
