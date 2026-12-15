<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
/**
 * A cover (photo or placeholder) with content laid over it, readable on any picture thanks to a dark gradient.
 *
 * Slots:
 * - default: the media; it sets the size of the cover (the overlay fills it).
 * - top: a row along the top edge, for badges and actions.
 * - bottom: text along the bottom edge, over the gradient; its text is white.
 *
 * The layers are stacked in one grid cell, not positioned, so a stretched link inside a slot
 * can still reach out to an ancestor of the cover.
 */
</script>

<template>
	<div class="cover-overlay">
		<div class="cover-overlay__media">
			<slot />
		</div>
		<div class="cover-overlay__shade" aria-hidden="true" />
		<div v-if="$slots.top" class="cover-overlay__top">
			<slot name="top" />
		</div>
		<div v-if="$slots.bottom" class="cover-overlay__bottom">
			<slot name="bottom" />
		</div>
	</div>
</template>

<style scoped lang="scss">
// Over a photo the theme colours do not apply: the shade and the text on it are black and white on purpose.
// The shade starts high enough for a title of two lines to be on it, even over a bright photo.
$shade: linear-gradient(transparent 30%, rgba(0, 0, 0, 0.72));
$on-photo-text: #fff;
$on-photo-text-shadow: 0 1px 3px rgba(0, 0, 0, 0.6);
$padding: calc(var(--default-grid-baseline) * 3);

.cover-overlay {
	display: grid;

	> * {
		grid-area: 1 / 1;
	}

	// An inline image would leave a baseline gap under it, which the shade then paints dark.
	// Only images are targeted, so that a placeholder keeps its own `display` whatever the rule order.
	&__media > :deep(img) {
		display: block;
		width: 100%;
	}

	// Grid items honor z-index without positioning, keeping stretched links intact while
	// preventing fading/composited media from painting over the gradient shade or text.
	&__shade {
		z-index: 1;
		background: $shade;
		pointer-events: none;
	}

	&__top,
	&__bottom {
		z-index: 2;
		padding: $padding;
		pointer-events: none;

		// The content is interactive; only the empty space lets clicks through.
		:deep(a),
		:deep(button) {
			pointer-events: auto;
		}
	}

	&__top {
		align-self: start;
		min-width: 0; // A grid item is as wide as its content by default: this keeps it to the cover, so that long labels shrink.
		display: flex;
		align-items: flex-start;
		justify-content: space-between;
		gap: var(--default-grid-baseline);
	}

	&__bottom {
		align-self: end;
		color: $on-photo-text;
		text-shadow: $on-photo-text-shadow;
	}
}
</style>
