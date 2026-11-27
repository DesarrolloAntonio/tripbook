<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { PlaceSummary } from '../api/types.ts'

import { t } from '@nextcloud/l10n'
import { computed } from 'vue'
import CategoryIcon from './CategoryIcon.vue'
import PlaceCardCover from './PlaceCardCover.vue'
import PlaceCardMenu from './PlaceCardMenu.vue'
import RatingStars from './RatingStars.vue'
import { usePlaceNavigation } from '../composables/usePlaceNavigation.ts'
import { statusLabel } from '../models/filterOptions.ts'
import { categoryPlural } from '../models/place.ts'
import { travelText } from '../utils/formatTravel.ts'

const props = defineProps<{
	place: PlaceSummary
	homeSet: boolean
}>()

const MAX_VISIBLE_TAGS = 3

const { placeLocation } = usePlaceNavigation()

/** The place opens beside the view it is listed in, so the filters stay in the URL. */
const target = computed(() => placeLocation(props.place.id))
const travel = computed(() => travelText(props.place.travel, props.homeSet))
const visibleTags = computed(() => props.place.tags.slice(0, MAX_VISIBLE_TAGS))
const hiddenTagCount = computed(() => props.place.tags.length - visibleTags.value.length)
</script>

<template>
	<article class="place-card">
		<div class="place-card__media">
			<PlaceCardCover :place="place" />
			<span class="place-card__badge place-card__badge--category">
				<CategoryIcon :category="place.category" :size="16" />
				{{ categoryPlural(place.category) }}
			</span>
			<span class="place-card__badge place-card__badge--status">{{ statusLabel(place.status) }}</span>
		</div>
		<div class="place-card__body">
			<h3 class="place-card__name">
				<!-- The link is stretched over the card; the menu stays above it. -->
				<RouterLink class="place-card__link" :to="target">
					{{ place.name }}
				</RouterLink>
			</h3>
			<p v-if="place.locationText" class="place-card__secondary">
				{{ place.locationText }}
			</p>
			<RatingStars v-if="place.rating !== null" :rating="place.rating" />
			<p v-if="travel" class="place-card__secondary">
				{{ travel }}
			</p>
			<ul v-if="visibleTags.length > 0" class="place-card__tags" :aria-label="t('tripbook', 'Tags')">
				<li v-for="tag in visibleTags" :key="tag">
					{{ tag }}
				</li>
				<li v-if="hiddenTagCount > 0">
					+{{ hiddenTagCount }}
				</li>
			</ul>
		</div>
		<PlaceCardMenu class="place-card__menu" :placeId="place.id" />
	</article>
</template>

<style scoped lang="scss">
.place-card {
	position: relative;
	display: flex;
	flex-direction: column;
	overflow: hidden;
	border-radius: var(--border-radius-large);
	background-color: var(--color-main-background);
	box-shadow: 0 0 0 1px var(--color-border);
	color: var(--color-main-text);

	&:hover,
	&:focus-within {
		box-shadow: 0 0 0 1px var(--color-primary-element);
	}

	&__link {
		color: inherit;

		// Stretched over the card, so that all of it opens the place.
		&::after {
			content: '';
			position: absolute;
			inset: 0;
			border-radius: var(--border-radius-large);
		}

		&:focus-visible {
			outline: none;

			&::after {
				outline: 2px solid var(--color-main-text);
				outline-offset: 2px;
			}
		}
	}

	&__menu {
		position: absolute;
		inset-block-end: var(--default-grid-baseline);
		inset-inline-end: var(--default-grid-baseline);
		z-index: 1;
	}

	&__media {
		position: relative;
	}

	&__badge {
		position: absolute;
		display: inline-flex;
		align-items: center;
		gap: var(--default-grid-baseline);
		padding: 0 calc(var(--default-grid-baseline) * 2);
		border-radius: var(--border-radius-pill);
		background-color: var(--color-main-background);
		font-size: var(--font-size-small);

		&--category {
			top: calc(var(--default-grid-baseline) * 2);
			inset-inline-start: calc(var(--default-grid-baseline) * 2);
		}

		&--status {
			top: calc(var(--default-grid-baseline) * 2);
			inset-inline-end: calc(var(--default-grid-baseline) * 2);
		}
	}

	&__body {
		display: flex;
		flex-direction: column;
		gap: var(--default-grid-baseline);
		padding: calc(var(--default-grid-baseline) * 3);
	}

	&__name {
		margin: 0;
		font-size: var(--font-size-normal);
		font-weight: bold;
	}

	&__secondary {
		margin: 0;
		color: var(--color-text-maxcontrast);
	}

	&__tags {
		display: flex;
		flex-wrap: wrap;
		gap: var(--default-grid-baseline);
		margin: 0;
		padding: 0;
		list-style: none;
		font-size: var(--font-size-small);
		color: var(--color-text-maxcontrast);
	}
}
</style>
