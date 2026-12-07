<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { TripSummary } from '../api/types.ts'

import { computed, ref, watch } from 'vue'
import TripIcon from 'vue-material-design-icons/BagSuitcaseOutline.vue'
import CalendarIcon from 'vue-material-design-icons/CalendarRangeOutline.vue'
import MapIcon from 'vue-material-design-icons/MapOutline.vue'
import ShareIcon from 'vue-material-design-icons/ShareVariantOutline.vue'
import CoverOverlay from './CoverOverlay.vue'
import { tripPhotoPreviewUrl } from '../api/trips.ts'
import { n, t } from '../l10n.ts'
import { isPlannedTrip, tripCoverCandidates, tripSummaryRange } from '../models/tripsFilter.ts'
import { BADGE_ICON_SIZE } from '../models/ui.ts'
import { RouteName } from '../routeNames.ts'
import { formatTripRange } from '../utils/formatTripDates.ts'

const props = defineProps<{
	trip: TripSummary
}>()

const COVER_WIDTH = 640
const COVER_HEIGHT = 480
const PLACEHOLDER_ICON_SIZE = 44

const candidateIndex = ref(0)
const candidates = computed(() => tripCoverCandidates(props.trip))
const activeCoverId = computed(() => candidates.value[candidateIndex.value] ?? null)

watch(candidates, () => {
	candidateIndex.value = 0
})

const planned = computed(() => isPlannedTrip(props.trip))
const range = computed(() => formatTripRange(tripSummaryRange(props.trip)))
const metaParts = computed(() => {
	const parts: string[] = []
	if (props.trip.stopCount > 0) {
		parts.push(n('tripbook', '%n stop', '%n stops', props.trip.stopCount))
	}
	if (props.trip.photoCount > 0) {
		parts.push(n('tripbook', '%n photo', '%n photos', props.trip.photoCount))
	}
	return parts
})

function onCoverError(): void {
	candidateIndex.value++
}
</script>

<template>
	<article class="trip-card">
		<CoverOverlay>
			<img
				v-if="activeCoverId !== null"
				class="trip-card__cover"
				:src="tripPhotoPreviewUrl(activeCoverId, COVER_WIDTH, COVER_HEIGHT)"
				alt=""
				loading="lazy"
				@error="onCoverError">
			<div
				v-else
				class="trip-card__placeholder"
				:class="{ 'trip-card__placeholder--planned': planned }"
				aria-hidden="true">
				<MapIcon v-if="planned" :size="PLACEHOLDER_ICON_SIZE" />
				<TripIcon v-else :size="PLACEHOLDER_ICON_SIZE" />
			</div>

			<template v-if="planned || trip.shared" #top>
				<span class="trip-card__badges">
					<span v-if="planned" class="trip-card__badge">
						<CalendarIcon :size="BADGE_ICON_SIZE" />
						{{ t('tripbook', 'Planned') }}
					</span>
					<span v-if="trip.shared" class="trip-card__badge">
						<ShareIcon :size="BADGE_ICON_SIZE" />
						{{ t('tripbook', 'Shared') }}
					</span>
				</span>
			</template>

			<template #bottom>
				<h3 class="trip-card__name">
					<RouterLink class="trip-card__link" :to="{ name: RouteName.Trip, params: { tripId: trip.id } }">
						{{ trip.name }}
					</RouterLink>
				</h3>
			</template>
		</CoverOverlay>

		<div class="trip-card__body">
			<p class="trip-card__range" :class="{ 'trip-card__range--empty': range === '' }">
				{{ range || t('tripbook', 'No dates yet') }}
			</p>
			<p class="trip-card__meta">
				<template v-if="metaParts.length > 0">
					{{ metaParts.join(' · ') }}
				</template>
				<template v-else>
					{{ t('tripbook', 'No stops yet') }}
				</template>
			</p>
		</div>
	</article>
</template>

<style scoped lang="scss">
@use '../styles/card.scss';
@use '../styles/cover.scss';

$space: calc(var(--default-grid-baseline) * 2);

.trip-card {
	position: relative;
	display: flex;
	flex-direction: column;
	height: 100%;
	overflow: hidden;
	border-radius: var(--border-radius-large);
	background-color: var(--color-main-background);
	color: var(--color-main-text);

	@include card.ring;

	&:hover,
	&:focus-within {
		@include card.ring(var(--color-primary-element));
	}

	@media (prefers-reduced-motion: no-preference) {
		transition: transform var(--animation-quick) ease;

		&:hover,
		&:focus-within {
			transform: translateY(calc(var(--default-grid-baseline) * -1));
		}
	}

	&__cover,
	&__placeholder {
		aspect-ratio: cover.$cover-aspect;
		width: 100%;
	}

	&__cover {
		object-fit: cover;
		background-color: var(--color-background-dark);
	}

	&__placeholder {
		display: grid;
		place-items: center;
		padding-bottom: calc(var(--default-grid-baseline) * 6);
		background: linear-gradient(135deg, var(--color-background-dark), var(--color-background-hover));
		color: var(--color-text-maxcontrast);

		&--planned {
			background: linear-gradient(135deg, var(--color-primary-element-light), var(--color-background-dark));
			color: var(--color-primary-element);
		}
	}

	&__badges {
		display: flex;
		flex-wrap: wrap;
		gap: var(--default-grid-baseline);
	}

	&__badge {
		@include cover.badge;
	}

	&__name {
		margin: 0;
		color: inherit; // Nextcloud colours headings; this one sits on the gradient.
		font-size: cover.$title-size-card;
		font-weight: bold;
		line-height: 1.25;
		display: -webkit-box;
		-webkit-line-clamp: 2;
		line-clamp: 2;
		-webkit-box-orient: vertical;
		overflow: hidden;
	}

	&__link {
		color: inherit;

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

	&__body {
		display: flex;
		flex-direction: column;
		gap: var(--default-grid-baseline);
		padding: calc(var(--default-grid-baseline) * 3);
	}

	&__range,
	&__meta {
		margin: 0;
		font-size: var(--font-size-small);
	}

	&__range {
		color: var(--color-main-text);

		&--empty {
			color: var(--color-text-maxcontrast);
		}
	}

	&__meta {
		color: var(--color-text-maxcontrast);
	}
}
</style>
