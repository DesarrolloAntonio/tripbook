<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
/** One choice among the icons or the colors of a category: a group of radio buttons drawn as tiles. */
const model = defineModel<string>({ required: true })

defineProps<{
	legend: string
	/** The radio group's name. */
	name: string
	choices: { key: string, label: string }[]
}>()

defineSlots<{
	/** What a tile shows. */
	default(props: { choice: string }): unknown
}>()
</script>

<template>
	<fieldset class="category-style-picker">
		<legend class="category-style-picker__legend">
			{{ legend }}
		</legend>
		<label
			v-for="choice in choices"
			:key="choice.key"
			class="category-style-picker__tile"
			:class="{ 'category-style-picker__tile--chosen': model === choice.key }"
			:title="choice.label">
			<input
				v-model="model"
				class="hidden-visually"
				type="radio"
				:name="name"
				:value="choice.key"
				:aria-label="choice.label">
			<slot :choice="choice.key" />
		</label>
	</fieldset>
</template>

<style scoped lang="scss">
.category-style-picker {
	display: flex;
	flex-wrap: wrap;
	gap: var(--default-grid-baseline);

	&__legend {
		margin-bottom: var(--default-grid-baseline);
		font-weight: bold;
	}

	&__tile {
		display: flex;
		align-items: center;
		justify-content: center;
		width: var(--default-clickable-area);
		height: var(--default-clickable-area);
		border: 2px solid transparent;
		border-radius: var(--border-radius-element);
		cursor: pointer;

		&:hover {
			background-color: var(--color-background-hover);
		}

		&:has(:focus-visible) {
			outline: 2px solid var(--color-main-text);
			outline-offset: 2px;
		}

		&--chosen {
			border-color: var(--color-primary-element);
			background-color: var(--color-primary-element-light);
		}
	}
}
</style>
