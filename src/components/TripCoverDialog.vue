<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { TripPhoto } from '../api/types.ts'
import type { StopDay } from '../models/tripStops.ts'

import { computed, ref, watch } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import CheckIcon from 'vue-material-design-icons/Check.vue'
import { tripPhotoPreviewUrl } from '../api/trips.ts'
import { useEscapeToClose } from '../composables/useEscapeToClose.ts'
import { t } from '../l10n.ts'
import { formatTimeRange } from '../utils/formatTripDates.ts'
import { dayHeading, dayKey } from '../utils/stopLabels.ts'

const open = defineModel<boolean>('open', { required: true })

const props = defineProps<{
	days: StopDay[]
	firstDate: string | null
	/** Explicitly chosen cover photo id, or null when using the automatic cover. */
	currentCoverId: string | null
	/** Currently displayed cover photo id (manual or automatic). */
	effectiveCoverId: string | null
	saving?: boolean
}>()

const emit = defineEmits<{
	select: [photoId: string | null]
}>()

useEscapeToClose(open)

const PREVIEW_SIZE = 256
const listEl = ref<HTMLElement | null>(null)

function findScrollContainer(el: HTMLElement): HTMLElement {
	let current: HTMLElement | null = el
	while (current !== null && current !== document.body && current !== document.documentElement) {
		const overflowY = getComputedStyle(current).overflowY
		if (overflowY === 'auto' || overflowY === 'scroll') {
			return current
		}
		current = current.parentElement
	}
	return el
}

function focusAndRevealCurrentCover(list: HTMLElement): void {
	const currentTile = list.querySelector<HTMLElement>('.trip-cover-dialog__tile--current')
	if (currentTile === null) {
		return
	}
	currentTile.focus({ preventScroll: true })
	if (typeof currentTile.scrollIntoView !== 'function') {
		return
	}
	const container = findScrollContainer(list)
	const containerRect = container.getBoundingClientRect()
	const tileRect = currentTile.getBoundingClientRect()
	const visible = tileRect.top >= containerRect.top && tileRect.bottom <= containerRect.bottom
	if (!visible) {
		currentTile.scrollIntoView({ behavior: 'instant', block: 'center' })
	}
}

/**
 * NcModal activates its focus trap after its enter transition (`@afterEnter`), focusing the first
 * tabbable control at the top of the dialog. Wait for focus to enter the modal before moving it to
 * the current cover tile and scrolling it into view so the trap does not pull the scroll back up.
 */
watch([open, listEl], ([isOpen, list], _prev, onCleanup) => {
	if (!isOpen || list === null) {
		return
	}
	const modal = list.closest<HTMLElement>('.modal-mask') ?? list
	let cancelled = false

	const revealAfterTrap = (): void => {
		queueMicrotask(() => {
			if (!cancelled && open.value && listEl.value !== null) {
				focusAndRevealCurrentCover(listEl.value)
			}
		})
	}

	if (modal.contains(document.activeElement)) {
		revealAfterTrap()
		onCleanup(() => {
			cancelled = true
		})
		return
	}

	const onFocusIn = (): void => {
		revealAfterTrap()
	}
	modal.addEventListener('focusin', onFocusIn, { once: true })
	onCleanup(() => {
		cancelled = true
		modal.removeEventListener('focusin', onFocusIn)
	})
}, { immediate: true })

interface DayPhotoItem {
	photo: TripPhoto
	stopName: string | null
	order: number
}

interface DayGroup {
	key: string
	heading: string
	items: DayPhotoItem[]
}

const dayGroups = computed<DayGroup[]>(() => {
	let order = 0
	const groups: DayGroup[] = []
	for (const day of props.days) {
		const items: DayPhotoItem[] = []
		for (const stop of day.stops) {
			for (const photo of stop.photos) {
				if (!photo.hidden) {
					items.push({ photo, stopName: stop.stop.name, order: ++order })
				}
			}
		}
		for (const photo of day.loose) {
			if (!photo.hidden) {
				items.push({ photo, stopName: null, order: ++order })
			}
		}
		if (items.length > 0) {
			groups.push({
				key: dayKey(day.date),
				heading: dayHeading(props.firstDate, day),
				items,
			})
		}
	}
	return groups
})

const buttons = computed(() => [{ label: t('tripbook', 'Close') }])

function photoLabel(item: DayPhotoItem): string {
	const parts: string[] = []
	if (item.photo.takenAt !== null) {
		parts.push(formatTimeRange(item.photo.takenAt, item.photo.takenAt))
	}
	if (item.stopName !== null && item.stopName.trim() !== '') {
		parts.push(item.stopName)
	}
	if (parts.length > 0) {
		return parts.join(' · ')
	}
	return t('tripbook', 'Photo {number}', { number: item.order })
}
</script>

<template>
	<NcDialog
		v-model:open="open"
		:name="t('tripbook', 'Choose cover')"
		size="large"
		:buttons="buttons">
		<div ref="listEl" class="trip-cover-dialog">
			<div v-if="props.currentCoverId !== null" class="trip-cover-dialog__toolbar">
				<NcButton
					variant="tertiary"
					:disabled="props.saving"
					@click="emit('select', null)">
					{{ t('tripbook', 'Use automatic') }}
				</NcButton>
			</div>

			<section v-for="group in dayGroups" :key="group.key" class="trip-cover-dialog__day">
				<h3 class="trip-cover-dialog__day-heading">
					{{ group.heading }}
				</h3>
				<div class="trip-cover-dialog__grid">
					<button
						v-for="item in group.items"
						:key="item.photo.id"
						type="button"
						class="trip-cover-dialog__tile"
						:class="{ 'trip-cover-dialog__tile--current': item.photo.id === props.effectiveCoverId }"
						:aria-pressed="item.photo.id === props.effectiveCoverId"
						:aria-label="photoLabel(item)"
						:disabled="props.saving"
						@click="emit('select', item.photo.id)">
						<img
							class="trip-cover-dialog__thumb"
							:src="tripPhotoPreviewUrl(item.photo.id, PREVIEW_SIZE, PREVIEW_SIZE)"
							:width="PREVIEW_SIZE"
							:height="PREVIEW_SIZE"
							alt=""
							loading="lazy">
						<span v-if="item.photo.id === props.effectiveCoverId" class="trip-cover-dialog__check" aria-hidden="true">
							<CheckIcon :size="16" />
						</span>
					</button>
				</div>
			</section>
		</div>
	</NcDialog>
</template>

<style scoped lang="scss">
.trip-cover-dialog {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 4);
	max-height: 65vh;
	overflow-y: auto;
	overflow-x: hidden;
	padding: var(--default-grid-baseline);

	// NcDialog switches to full-screen below 512px wide or 400px tall and scrolls in .dialog__content.
	@media (max-width: 512px), (max-height: 400px) {
		max-height: none;
		overflow: visible;
	}

	&__toolbar {
		display: flex;
		justify-content: flex-end;
	}

	&__day {
		display: flex;
		flex-direction: column;
		gap: calc(var(--default-grid-baseline) * 2);
	}

	&__day-heading {
		margin: 0;
		color: var(--color-text-maxcontrast);
		font-size: var(--font-size-small);
		font-weight: 600;
	}

	&__grid {
		display: grid;
		grid-template-columns: repeat(auto-fill, minmax(112px, 1fr));
		gap: calc(var(--default-grid-baseline) * 2);

		@media (max-width: 480px) {
			grid-template-columns: repeat(3, minmax(0, 1fr));
		}
	}

	button.trip-cover-dialog__tile {
		position: relative;
		display: block;
		width: 100%;
		aspect-ratio: 1;
		margin: 0;
		padding: 0;
		overflow: hidden;
		border: 2px solid var(--color-border);
		border-radius: var(--border-radius-element);
		background-color: var(--color-background-dark);
		cursor: pointer;

		&:hover:not(:disabled) {
			border-color: var(--color-border-maxcontrast);
		}

		&:focus-visible {
			outline: 2px solid var(--color-primary-element);
			outline-offset: 2px;
		}

		&:disabled {
			opacity: 0.6;
			cursor: progress;
		}
	}

	button.trip-cover-dialog__tile--current {
		border-color: var(--color-primary-element);
		box-shadow: 0 0 0 2px var(--color-primary-element);
	}

	&__thumb {
		position: absolute;
		inset: 0;
		display: block;
		width: 100%;
		height: 100%;
		object-fit: cover;
	}

	&__check {
		position: absolute;
		top: calc(var(--default-grid-baseline) * 1.5);
		inset-inline-end: calc(var(--default-grid-baseline) * 1.5);
		display: inline-flex;
		align-items: center;
		justify-content: center;
		width: 24px;
		height: 24px;
		border-radius: 50%;
		background-color: var(--color-primary-element);
		color: var(--color-primary-element-text);
		box-shadow: 0 1px 3px var(--color-box-shadow);
	}
}
</style>
