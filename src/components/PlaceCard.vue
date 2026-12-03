<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { PlaceSummary } from '../api/types.ts'

import { n, t } from '@nextcloud/l10n'
import { computed } from 'vue'
import VisitedIcon from 'vue-material-design-icons/CheckCircleOutline.vue'
import CategoryBadge from './CategoryBadge.vue'
import CoverOverlay from './CoverOverlay.vue'
import PlaceCardMenu from './PlaceCardMenu.vue'
import PlaceCover from './PlaceCover.vue'
import RatingStars from './RatingStars.vue'
import { usePlaceNavigation } from '../composables/usePlaceNavigation.ts'
import { statusLabel } from '../models/filterOptions.ts'
import { BADGE_ICON_SIZE } from '../models/ui.ts'
import { useCategoriesStore } from '../stores/categories.ts'
import { travelText } from '../utils/formatTravel.ts'

const props = defineProps<{
	place: PlaceSummary
	homeSet: boolean
}>()

const MAX_VISIBLE_TAGS = 3

const { placeLocation } = usePlaceNavigation()
const categories = useCategoriesStore()

/** The place opens beside the view it is listed in, so the filters stay in the URL. */
const target = computed(() => placeLocation(props.place.id))
const travel = computed(() => travelText(props.place.travel, props.homeSet))
const visibleTags = computed(() => props.place.tags.slice(0, MAX_VISIBLE_TAGS))
const hiddenTagCount = computed(() => props.place.tags.length - visibleTags.value.length)
</script>

<template>
	<article class="place-card">
		<CoverOverlay>
			<PlaceCover :place="place" />
			<template #top>
				<span class="place-card__badges">
					<CategoryBadge :look="categories.lookOf(place.category)" />
					<!-- Only the exception is marked: most places are planned. -->
					<span v-if="place.status === 'visited'" class="place-card__status">
						<VisitedIcon :size="BADGE_ICON_SIZE" />
						{{ statusLabel(place.status) }}
					</span>
				</span>
				<PlaceCardMenu class="place-card__menu" :place="place" />
			</template>
			<template #bottom>
				<h3 class="place-card__name">
					<!-- The link is stretched over the card; the menu stays above it. -->
					<RouterLink class="place-card__link" :to="target">
						{{ place.name }}
					</RouterLink>
				</h3>
			</template>
		</CoverOverlay>
		<div class="place-card__body">
			<!-- Always there, so that cards without a location are as tall as the others. -->
			<p class="place-card__location">
				{{ place.locationText }}
			</p>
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
@use '../styles/card.scss';
@use '../styles/cover.scss';

$space: calc(var(--default-grid-baseline) * 2);
$chip-height: calc(var(--default-grid-baseline) * 6);
// Narrower cards show the category as its icon only; container queries take no CSS variables.
$small-card: 240px;

.place-card {
	position: relative;
	display: flex;
	flex-direction: column;
	height: 100%; // Fills its grid cell, so wrapped content in one card does not unbalance the row.
	overflow: hidden;
	border-radius: var(--border-radius-large);
	background-color: var(--color-main-background);
	color: var(--color-main-text);

	@include card.ring;
	container-type: inline-size; // The badges below adapt to the card's width (the card size the user picked).

	&:hover,
	&:focus-within {
		@include card.ring(var(--color-primary-element));
	}

	// Only the movement is motion; the highlight above stays for those who prefer none.
	@media (prefers-reduced-motion: no-preference) {
		transition: transform var(--animation-quick) ease;

		&:hover,
		&:focus-within {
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

	// One row: a long category is cut so that the status stays whole beside it.
	&__badges {
		display: flex;
		min-width: 0;
		gap: var(--default-grid-baseline);
	}

	&__status {
		@include cover.badge;
		flex-shrink: 0;
	}

	// A small card has no room for the category name beside the status: its icon stands for it
	// (the name stays for screen readers and in the tooltip).
	@container (width < #{$small-card}) {
		:deep(.category-badge__label) {
			position: absolute;
			width: 1px;
			height: 1px;
			overflow: hidden;
			clip-path: inset(50%);
			white-space: nowrap;
		}
	}

	&__menu {
		@include cover.chip;
		position: relative;
		z-index: 1;
	}

	&__name {
		margin: 0;
		color: inherit; // Nextcloud colours headings; this one sits on the gradient.
		font-size: cover.$title-size-card;
		font-weight: bold;

		// Two lines at most, so that a long name does not cover the photo.
		display: -webkit-box;
		-webkit-box-orient: vertical;
		-webkit-line-clamp: 2;
		line-clamp: 2;
		overflow: hidden;
	}

	&__location {
		min-height: 1lh;
		margin: 0;
		overflow: hidden;
		text-overflow: ellipsis;
		white-space: nowrap;
	}

	&__body {
		display: flex;
		flex: 1;
		flex-direction: column;
		gap: $space;
		padding: calc(var(--default-grid-baseline) * 3);
	}

	&__meta {
		display: flex;
		flex-wrap: wrap;
		align-items: center;
		justify-content: space-between;
		gap: var(--default-grid-baseline) $space;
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
			padding: 0 $space;
			border-radius: var(--border-radius-pill);
			background-color: var(--color-background-dark);
			font-size: var(--font-size-small);
			line-height: $chip-height;
			color: var(--color-text-maxcontrast);
		}
	}
}
</style>
