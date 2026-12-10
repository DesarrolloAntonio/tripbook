<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { PhotoMoves } from '../models/tripStops.ts'

import NcButton from '@nextcloud/vue/components/NcButton'
import { t } from '../l10n.ts'
import { stopTitle } from '../utils/stopLabels.ts'

const props = defineProps<{
	/** What can be done with the photo on screen. */
	moves: PhotoMoves
	/** Whether this photo is already the chosen cover of the trip. */
	isCover?: boolean
}>()

const emit = defineEmits<{
	/** A new stop starts at the photo, taking the later photos of `stopId` with it. */
	split: [stopId: string]
	/** The photo goes to that stop. */
	move: [stopId: string]
	/** This photo becomes the trip cover. */
	setCover: []
	/** Leaves this photo out of the trip without touching the file in Files. */
	hide: []
}>()
</script>

<template>
	<div class="trip-photo-moves">
		<NcButton :disabled="props.isCover" @click="emit('setCover')">
			{{ props.isCover ? t('tripbook', 'Trip cover') : t('tripbook', 'Set as cover') }}
		</NcButton>
		<NcButton v-if="props.moves.splitOf" @click="emit('split', props.moves.splitOf)">
			{{ t('tripbook', 'Start a new stop here') }}
		</NcButton>
		<NcButton v-if="props.moves.previous" :title="stopTitle(props.moves.previous)" @click="emit('move', props.moves.previous.stop.id)">
			{{ t('tripbook', 'Move to the previous stop') }}
		</NcButton>
		<NcButton v-if="props.moves.next" :title="stopTitle(props.moves.next)" @click="emit('move', props.moves.next.stop.id)">
			{{ t('tripbook', 'Move to the next stop') }}
		</NcButton>
		<NcButton @click="emit('hide')">
			{{ t('tripbook', 'Hide from trip') }}
		</NcButton>
	</div>
</template>

<style scoped lang="scss">
.trip-photo-moves {
	display: flex;
	flex-wrap: wrap;
	gap: calc(var(--default-grid-baseline) * 2);
}

@media (width <= 768px) {
	.trip-photo-moves {
		flex-wrap: nowrap;
		width: max-content;
		white-space: nowrap;
	}
}
</style>
