<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { PhotoMoves } from '../models/tripStops.ts'

import { t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import { stopTitle } from '../utils/stopLabels.ts'

const props = defineProps<{
	/** What can be done with the photo on screen. */
	moves: PhotoMoves
}>()

const emit = defineEmits<{
	/** A new stop starts at the photo, taking the later photos of `stopId` with it. */
	split: [stopId: string]
	/** The photo goes to that stop. */
	move: [stopId: string]
}>()
</script>

<template>
	<div class="trip-photo-moves">
		<NcButton v-if="props.moves.splitOf" @click="emit('split', props.moves.splitOf)">
			{{ t('tripbook', 'Start a new stop here') }}
		</NcButton>
		<NcButton v-if="props.moves.previous" :title="stopTitle(props.moves.previous)" @click="emit('move', props.moves.previous.stop.id)">
			{{ t('tripbook', 'Move to the previous stop') }}
		</NcButton>
		<NcButton v-if="props.moves.next" :title="stopTitle(props.moves.next)" @click="emit('move', props.moves.next.stop.id)">
			{{ t('tripbook', 'Move to the next stop') }}
		</NcButton>
	</div>
</template>

<style scoped lang="scss">
.trip-photo-moves {
	display: flex;
	flex-wrap: wrap;
	gap: calc(var(--default-grid-baseline) * 2);
}
</style>
