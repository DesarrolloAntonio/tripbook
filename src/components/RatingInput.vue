<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import { n, t } from '@nextcloud/l10n'
import StarIcon from 'vue-material-design-icons/Star.vue'
import StarOutlineIcon from 'vue-material-design-icons/StarOutline.vue'
import { MAX_RATING } from '../models/place.ts'

const props = defineProps<{
	rating: number | null
}>()

const emit = defineEmits<{
	'update:rating': [rating: number | null]
}>()

const STARS = Array.from({ length: MAX_RATING }, (_, index) => index + 1)

/** Choosing the current rating again takes it back. */
function choose(star: number): void {
	emit('update:rating', star === props.rating ? null : star)
}
</script>

<template>
	<div class="rating-input" role="group" :aria-label="t('tripbook', 'Rating')">
		<button
			v-for="star in STARS"
			:key="star"
			type="button"
			class="rating-input__star"
			:aria-label="n('tripbook', '%n star', '%n stars', star)"
			:aria-pressed="star === rating"
			@click="choose(star)">
			<component :is="star <= (rating ?? 0) ? StarIcon : StarOutlineIcon" :size="24" />
		</button>
	</div>
</template>

<style scoped lang="scss">
.rating-input {
	display: inline-flex;

	&__star {
		display: inline-flex;
		padding: 0;
		border: 0;
		background: none;
		color: var(--color-warning-text);
		cursor: pointer;

		&:focus-visible {
			outline: 2px solid var(--color-main-text);
			border-radius: var(--border-radius-small);
		}
	}
}
</style>
