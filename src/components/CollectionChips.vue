<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { Collection } from '../api/types.ts'

import { t } from '@nextcloud/l10n'
import { toRef } from 'vue'
import NcChip from '@nextcloud/vue/components/NcChip'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import { usePlaceMemberships } from '../composables/usePlaceMemberships.ts'

const props = defineProps<{
	placeId: string
}>()

const { joined, joinable, join, leave } = usePlaceMemberships(toRef(props, 'placeId'))

function onPick(collection: Collection | null): void {
	if (collection !== null) {
		void join(collection.id)
	}
}
</script>

<template>
	<div class="collection-chips">
		<ul v-if="joined.length > 0" class="collection-chips__list" :aria-label="t('tripbook', 'Collections')">
			<li v-for="collection in joined" :key="collection.id">
				<NcChip
					:text="collection.name"
					:ariaLabelClose="t('tripbook', 'Remove from {name}', { name: collection.name })"
					@close="leave(collection.id)" />
			</li>
		</ul>
		<NcSelect
			v-if="joinable.length > 0"
			:modelValue="null"
			:options="joinable"
			label="name"
			:placeholder="t('tripbook', 'Add to a collection')"
			:ariaLabelCombobox="t('tripbook', 'Add to a collection')"
			@update:modelValue="onPick" />
	</div>
</template>

<style scoped lang="scss">
.collection-chips {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 2);

	&__list {
		display: flex;
		flex-wrap: wrap;
		gap: var(--default-grid-baseline);
		margin: 0;
		padding: 0;
		list-style: none;
	}
}
</style>
