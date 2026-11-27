<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<div class="place-card-skeleton" aria-hidden="true">
		<div class="place-card-skeleton__cover" />
		<div class="place-card-skeleton__line place-card-skeleton__line--meta" />
		<div class="place-card-skeleton__line place-card-skeleton__line--chips" />
	</div>
</template>

<style scoped lang="scss">
@use '../styles/cover.scss';

.place-card-skeleton {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 2);
	padding-bottom: calc(var(--default-grid-baseline) * 3);
	border-radius: var(--border-radius-large);
	box-shadow: 0 0 0 1px var(--color-border);

	&__cover {
		aspect-ratio: cover.$cover-aspect;
		border-radius: var(--border-radius-large) var(--border-radius-large) 0 0;
		background-color: var(--color-background-dark);
	}

	&__line {
		height: calc(var(--default-grid-baseline) * 3);
		margin: 0 calc(var(--default-grid-baseline) * 3);
		border-radius: var(--border-radius-small);
		background-color: var(--color-background-dark);

		&--meta {
			height: calc(var(--default-grid-baseline) * 5);
		}

		&--chips {
			width: 60%;
			height: calc(var(--default-grid-baseline) * 6);
			border-radius: var(--border-radius-pill);
		}
	}
}
</style>
