<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { PlaceSummary } from '../api/types.ts'
import type { WithCover } from '../utils/bannerPlace.ts'

import { computed, ref, watchEffect } from 'vue'
import PauseIcon from 'vue-material-design-icons/Pause.vue'
import PlayIcon from 'vue-material-design-icons/Play.vue'
import CoverOverlay from './CoverOverlay.vue'
import { photoPreviewUrl } from '../api/photos.ts'
import { usePlaceNavigation } from '../composables/usePlaceNavigation.ts'
import { useSlideshow } from '../composables/useSlideshow.ts'
import { n, t } from '../l10n.ts'
import { BANNER_PREVIEW_WIDTH, coverPreviewSize } from '../utils/coverPreview.ts'

type BannerPlace = WithCover<Pick<PlaceSummary, 'id' | 'name' | 'coverPhotoId'>>

const props = defineProps<{
	/** The places whose covers the banner shows in turn; at least one. */
	places: BannerPlace[]
	placeCount: number
	collectionCount: number
	/** Planned (not yet visited) places count; when 0, the heading switches from "Your next adventures" to "Your travel library". */
	plannedCount?: number
}>()

const { placeLocation } = usePlaceNavigation()
const { index, paused, rotating, show, togglePause, hold, release } = useSlideshow(computed(() => props.places.length))

const previewSize = coverPreviewSize(BANNER_PREVIEW_WIDTH)
const current = computed(() => props.places[index.value] ?? props.places[0])
const heading = computed(() => props.plannedCount === 0
	? t('tripbook', 'Your travel library')
	: t('tripbook', 'Your next adventures'))
const summary = computed(() => {
	const base = t('tripbook', '{places} in {collections}', {
		places: n('tripbook', '%n place', '%n places', props.placeCount),
		collections: n('tripbook', '%n collection', '%n collections', props.collectionCount),
	})
	if (props.plannedCount !== undefined && props.plannedCount > 0 && props.plannedCount < props.placeCount) {
		return `${t('tripbook', '{count} to visit', { count: props.plannedCount })} · ${base}`
	}
	return base
})

// Only the covers shown so far and the next one are loaded, not every slide up front.
const loaded = ref(new Set<string>())
watchEffect(() => {
	const next = props.places[(index.value + 1) % props.places.length]
	for (const place of [current.value, next]) {
		if (place !== undefined) {
			loaded.value.add(place.id)
		}
	}
})
function imageUrl(place: BannerPlace): string {
	return photoPreviewUrl(place.coverPhotoId, previewSize.width, previewSize.height)
}
</script>

<template>
	<section
		class="places-banner"
		:aria-label="heading"
		aria-roledescription="carousel"
		@mouseenter="hold"
		@mouseleave="release"
		@focusin="hold"
		@focusout="release">
		<CoverOverlay>
			<div class="places-banner__slides">
				<template v-for="(place, slide) in places" :key="place.id">
					<img
						v-if="loaded.has(place.id)"
						class="places-banner__image"
						:class="{ 'places-banner__image--current': slide === index }"
						:src="imageUrl(place)"
						alt="">
				</template>
			</div>
			<template #bottom>
				<div class="places-banner__text">
					<div>
						<h2 class="places-banner__title">
							{{ heading }}
						</h2>
						<p class="places-banner__summary">
							{{ summary }}
						</p>
					</div>
					<div v-if="current" class="places-banner__side">
						<!-- Announced when the user changes the slide, not every time the timer does. -->
						<RouterLink class="places-banner__credit" :to="placeLocation(current.id)" :aria-live="rotating ? 'off' : 'polite'">
							{{ current.name }}
						</RouterLink>
						<div v-if="places.length > 1" class="places-banner__controls">
							<button
								type="button"
								class="places-banner__pause"
								:aria-label="paused ? t('tripbook', 'Resume slideshow') : t('tripbook', 'Pause slideshow')"
								:aria-pressed="paused"
								@click="togglePause">
								<PlayIcon v-if="paused" :size="16" />
								<PauseIcon v-else :size="16" />
							</button>
							<div class="places-banner__dots">
								<button
									v-for="(place, slide) in places"
									:key="place.id"
									type="button"
									class="places-banner__dot"
									:aria-label="t('tripbook', 'Show {name}', { name: place.name })"
									:aria-current="slide === index"
									@click="show(slide)" />
							</div>
						</div>
					</div>
				</div>
			</template>
		</CoverOverlay>
	</section>
</template>

<style scoped lang="scss">
@use '../styles/cover.scss';

$banner-height: clamp(140px, 22vw, 280px);
$fade: 1s ease-in-out;
// Over a photo the theme colours do not apply (see CoverOverlay).
$dot-color: #fff;
$dot-size: 8px;

.places-banner {
	// The search bar above and the grid below bring their own spacing.
	margin: 0 calc(var(--default-grid-baseline) * 4);
	border-radius: var(--border-radius-container-large);
	overflow: hidden;

	// Above the fading covers: composited opacity images otherwise paint over the shade and text
	// during crossfades. Grid items honor z-index unpositioned.
	:deep(.cover-overlay__shade) {
		z-index: 1;
	}

	:deep(.cover-overlay__bottom) {
		z-index: 2;
	}

	&__slides {
		display: grid;
		height: $banner-height;
		background-color: var(--color-background-dark);
	}

	&__image {
		grid-area: 1 / 1;
		width: 100%;
		height: 100%;
		object-fit: cover;
		// The banner is a thin strip of the photo: travel photos have sky on top, the place lower down.
		object-position: 50% 65%;
		opacity: 0;
		transition: opacity $fade;

		&--current {
			opacity: 1;
		}

		@media (prefers-reduced-motion: reduce) {
			transition: none;
		}
	}

	&__text {
		display: flex;
		align-items: flex-end;
		justify-content: space-between;
		gap: calc(var(--default-grid-baseline) * 2);
		padding: calc(var(--default-grid-baseline) * 2);
	}

	&__title {
		margin: 0;
		font-size: cover.$title-size-banner;
		line-height: 1.2;
		color: inherit;
	}

	@media (max-width: 600px) {
		// On compact mobile banners the heading sits higher than the default 30% shade stop.
		:deep(.cover-overlay__shade) {
			background: linear-gradient(rgba(0, 0, 0, 0.32) 0%, rgba(0, 0, 0, 0.58) 45%, rgba(0, 0, 0, 0.82) 100%);
		}

		&__text {
			flex-wrap: wrap;
			padding: var(--default-grid-baseline);
		}

		&__title {
			font-size: 1.25rem;
		}
	}

	&__summary {
		margin: 0;
	}

	&__side {
		display: flex;
		flex-direction: column;
		align-items: flex-end;
		gap: var(--default-grid-baseline);
	}

	&__credit {
		color: inherit;
		font-size: var(--font-size-small);
		opacity: 0.85;
		white-space: nowrap;

		&:hover,
		&:focus-visible {
			opacity: 1;
			text-decoration: underline;
		}
	}

	&__controls {
		display: flex;
		align-items: center;
		gap: var(--default-grid-baseline);
	}

	&__pause {
		display: flex;
		align-items: center;
		justify-content: center;
		width: calc(var(--default-grid-baseline) * 6);
		height: calc(var(--default-grid-baseline) * 6);
		min-height: 0;
		margin: 0;
		padding: 0;
		border: none;
		border-radius: 50%;
		background: none;
		color: $dot-color;
		opacity: 0.75;
		cursor: pointer;

		&:hover,
		&:focus-visible {
			opacity: 1;
		}
	}

	&__dots {
		display: flex;
	}

	&__dot {
		// The button is the size of a click target; the dot is drawn inside it.
		display: flex;
		align-items: center;
		justify-content: center;
		width: calc(var(--default-grid-baseline) * 6);
		height: calc(var(--default-grid-baseline) * 6);
		min-height: 0;
		margin: 0;
		padding: 0;
		border: none;
		background: none;

		&::after {
			content: '';
			width: $dot-size;
			height: $dot-size;
			border-radius: 50%;
			background-color: $dot-color;
			opacity: 0.5;
			transition: opacity 0.2s;
		}

		&[aria-current='true']::after,
		&:hover::after,
		&:focus-visible::after {
			opacity: 1;
		}
	}
}
</style>
