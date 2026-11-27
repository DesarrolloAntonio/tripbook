<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import { n } from '@nextcloud/l10n'
import StarIcon from 'vue-material-design-icons/Star.vue'
import StarOutlineIcon from 'vue-material-design-icons/StarOutline.vue'
import { MAX_RATING } from '../models/place.ts'

defineProps<{
	rating: number
}>()

const STARS = Array.from({ length: MAX_RATING }, (_, index) => index + 1)
</script>

<template>
	<span class="rating-stars" role="img" :aria-label="n('tripbook', '%n star', '%n stars', rating)">
		<component
			:is="star <= rating ? StarIcon : StarOutlineIcon"
			v-for="star in STARS"
			:key="star"
			:class="star <= rating ? 'rating-stars__star--filled' : 'rating-stars__star--empty'"
			:size="16" />
	</span>
</template>

<style scoped lang="scss">
.rating-stars {
	display: inline-flex;

	&__star--filled {
		color: var(--color-warning-text);
	}

	&__star--empty {
		color: var(--color-text-maxcontrast);
	}
}
</style>
