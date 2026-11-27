<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { PlaceSummary } from '../api/types.ts'

import { n, t } from '@nextcloud/l10n'
import { computed } from 'vue'
import CategoryIcon from './CategoryIcon.vue'
import CoverOverlay from './CoverOverlay.vue'
import PlaceCardCover from './PlaceCardCover.vue'
import PlaceCardMenu from './PlaceCardMenu.vue'
import RatingStars from './RatingStars.vue'
import { usePlaceNavigation } from '../composables/usePlaceNavigation.ts'
import { statusLabel } from '../models/filterOptions.ts'
import { categoryName } from '../models/place.ts'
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
		<CoverOverlay>
			<PlaceCardCover :place="place" />
			<template #top>
				<span class="place-card__badges">
					<span class="place-card__badge">
						<CategoryIcon :category="place.category" :size="16" />
						{{ categoryName(place.category) }}
					</span>
					<span class="place-card__badge">{{ statusLabel(place.status) }}</span>
				</span>
				<PlaceCardMenu class="place-card__menu" :placeId="place.id" />
			</template>
			<template #bottom>
				<h3 class="place-card__name">
					<!-- The link is stretched over the card; the menu stays above it. -->
					<RouterLink class="place-card__link" :to="target">
						{{ place.name }}
					</RouterLink>
				</h3>
				<p v-if="place.locationText" class="place-card__location">
					{{ place.locationText }}
				</p>
			</template>
		</CoverOverlay>
		<div class="place-card__body">
			<p class="place-card__meta">
				<span v-if="travel">{{ travel }}</span>
				<RatingStars v-if="place.rating !== null" :rating="place.rating" />
			</p>
			<div class="place-card__tags">
				<ul v-if="visibleTags.length > 0" :aria-label="t('tripbook', 'Tags')">
					<li v-for="tag in visibleTags" :key="tag">
						{{ tag }}
					</li>
					<li v-if="hiddenTagCount > 0" :aria-label="n('tripbook', '%n more tag', '%n more tags', hiddenTagCount)">
						+{{ hiddenTagCount }}
					</li>
				</ul>
			</div>
		</div>
	</article>
</template>

<style scoped lang="scss">
$gap: calc(var(--default-grid-baseline) * 2);
$chip-height: calc(var(--default-grid-baseline) * 6);

.place-card {
	position: relative;
	display: flex;
	flex-direction: column;
	height: 100%; // Fills its grid cell, so wrapped content in one card does not unbalance the row.
	overflow: hidden;
	border-radius: var(--border-radius-large);
	background-color: var(--color-main-background);
	box-shadow: 0 0 0 1px var(--card-ring, var(--color-border)), var(--card-elevation, 0 0 0 transparent);
	color: var(--color-main-text);

	&:hover,
	&:focus-within {
		--card-ring: var(--color-primary-element);
	}

	@media (prefers-reduced-motion: no-preference) {
		transition: transform var(--animation-quick) ease, box-shadow var(--animation-quick) ease;

		&:hover,
		&:focus-within {
			--card-elevation: 0 6px 16px var(--color-box-shadow);
			transform: translateY(calc(var(--default-grid-baseline) * -1));
		}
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

	&__badges {
		display: flex;
		flex-wrap: wrap;
		gap: var(--default-grid-baseline);
	}

	&__badge {
		display: inline-flex;
		align-items: center;
		gap: var(--default-grid-baseline);
		padding: 0 $gap;
		border-radius: var(--border-radius-pill);
		background-color: var(--color-main-background);
		font-size: var(--font-size-small);
	}

	&__menu {
		position: relative;
		z-index: 1;
		border-radius: var(--border-radius-pill);
		background-color: var(--color-main-background);
	}

	&__name {
		margin: 0;
		color: inherit; // Nextcloud colours headings; this one sits on the gradient.
		font-size: var(--font-size-large, 1.15em);
		font-weight: bold;
	}

	&__location {
		margin: 0;
	}

	&__body {
		display: flex;
		flex: 1;
		flex-direction: column;
		gap: $gap;
		padding: calc(var(--default-grid-baseline) * 3);
	}

	&__meta {
		display: flex;
		flex-wrap: wrap;
		align-items: center;
		justify-content: space-between;
		gap: var(--default-grid-baseline) $gap;
		min-height: calc(var(--default-grid-baseline) * 5);
		margin: 0;
		color: var(--color-text-maxcontrast);
	}

	// Always there, so that cards without tags are as tall as the others.
	&__tags {
		min-height: $chip-height;

		ul {
			display: flex;
			flex-wrap: wrap;
			gap: var(--default-grid-baseline);
			margin: 0;
			padding: 0;
			list-style: none;
		}

		li {
			padding: 0 $gap;
			border-radius: var(--border-radius-pill);
			background-color: var(--color-background-dark);
			font-size: var(--font-size-small);
			line-height: $chip-height;
			color: var(--color-text-maxcontrast);
		}
	}
}
</style>
