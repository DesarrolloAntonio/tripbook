<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { PlaceSummary } from '../api/types.ts'
import type { WithCover } from '../utils/bannerPlace.ts'

import { n, t } from '@nextcloud/l10n'
import { computed } from 'vue'
import CoverOverlay from './CoverOverlay.vue'
import { photoPreviewUrl } from '../api/photos.ts'
import { usePlaceNavigation } from '../composables/usePlaceNavigation.ts'
import { BANNER_PREVIEW_WIDTH, coverPreviewSize } from '../utils/coverPreview.ts'

const props = defineProps<{
	/** The place whose cover fills the banner. */
	place: WithCover<Pick<PlaceSummary, 'id' | 'name' | 'coverPhotoId'>>
	placeCount: number
	collectionCount: number
}>()

const { placeLocation } = usePlaceNavigation()

const previewSize = coverPreviewSize(BANNER_PREVIEW_WIDTH)
const imageUrl = computed(() => photoPreviewUrl(props.place.coverPhotoId, previewSize.width, previewSize.height))
const summary = computed(() => t('tripbook', '{places} in {collections}', {
	places: n('tripbook', '%n place', '%n places', props.placeCount),
	collections: n('tripbook', '%n collection', '%n collections', props.collectionCount),
}))
</script>

<template>
	<section class="places-banner">
		<CoverOverlay>
			<img class="places-banner__image" :src="imageUrl" alt="">
			<template #bottom>
				<div class="places-banner__text">
					<div>
						<h2 class="places-banner__title">
							{{ t('tripbook', 'Your next adventures') }}
						</h2>
						<p class="places-banner__summary">
							{{ summary }}
						</p>
					</div>
					<RouterLink class="places-banner__credit" :to="placeLocation(place.id)">
						{{ place.name }}
					</RouterLink>
				</div>
			</template>
		</CoverOverlay>
	</section>
</template>

<style scoped lang="scss">
@use '../styles/cover.scss';

$banner-height: clamp(140px, 22vw, 280px);

.places-banner {
	// The search bar above and the grid below bring their own spacing.
	margin: 0 calc(var(--default-grid-baseline) * 4);
	border-radius: var(--border-radius-container-large);
	overflow: hidden;

	&__image {
		height: $banner-height;
		object-fit: cover;
		background-color: var(--color-background-dark);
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
		color: inherit;
	}

	&__summary {
		margin: 0;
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
}
</style>
