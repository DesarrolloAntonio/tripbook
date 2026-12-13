/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { ComputedRef } from 'vue'
import type { TripPhoto, TripRoute } from '../api/types.ts'
import type { StopDay } from '../models/tripStops.ts'

import { computed, ref } from 'vue'
import { photosAsShown, straightRoute } from '../models/tripStops.ts'
import { ALL_DAYS, dayKey } from '../utils/stopLabels.ts'

export interface TripViewStateOptions {
	days: ComputedRef<StopDay[]>
	allPhotos: ComputedRef<TripPhoto[]>
	allBrowsed?: ComputedRef<TripPhoto[]>
	fullRoute: ComputedRef<TripRoute>
	dayRouteFor: (day: string) => TripRoute | undefined
	canOpenPhotos?: () => boolean
	onUnfoldDay?: (day: string) => void
}

/**
 * Shared day-filtering and photo-lightbox selection state used by both `TripView` and
 * `PublicTripView`. Keeps the lightbox pinned by photo id (so reordering or hiding photos stays
 * stable) and falls back to `ALL_DAYS` if the selected day disappears.
 */
export function useTripViewState(options: TripViewStateOptions) {
	const selectedDay = ref(ALL_DAYS)
	const lightboxPhotoId = ref<string | null>(null)
	const lightboxClusterIds = ref<string[] | null>(null)

	const activeDay = computed(() => options.days.value.some((day) => dayKey(day.date) === selectedDay.value) ? selectedDay.value : ALL_DAYS)
	const firstDate = computed(() => options.days.value[0]?.date ?? null)
	const shownDays = computed(() => activeDay.value === ALL_DAYS ? options.days.value : options.days.value.filter((day) => dayKey(day.date) === activeDay.value))
	const shownStops = computed(() => shownDays.value.flatMap((day) => day.stops))
	const shownBrowsed = computed(() => {
		if (activeDay.value === ALL_DAYS && options.allBrowsed !== undefined) {
			return options.allBrowsed.value
		}
		return photosAsShown(shownDays.value)
	})
	const shownMapPhotos = computed(() => activeDay.value === ALL_DAYS ? options.allPhotos.value : shownBrowsed.value)
	const shownRoute = computed<TripRoute>(() => {
		if (activeDay.value === ALL_DAYS) {
			return options.fullRoute.value
		}
		return options.dayRouteFor(activeDay.value) ?? straightRoute(shownStops.value)
	})

	const lightboxPhotos = computed(() => {
		if (lightboxClusterIds.value === null) {
			return shownBrowsed.value
		}
		const ids = new Set(lightboxClusterIds.value)
		return shownBrowsed.value.filter((photo) => ids.has(photo.id))
	})

	const lightboxIndex = computed({
		get: () => {
			const index = lightboxPhotos.value.findIndex((photo) => photo.id === lightboxPhotoId.value)
			return index === -1 ? null : index
		},
		set: (index) => {
			if (index === null) {
				closeLightbox()
				return
			}
			lightboxPhotoId.value = lightboxPhotos.value[index]?.id ?? null
		},
	})

	function selectDay(key: string): void {
		selectedDay.value = key
		if (key !== ALL_DAYS) {
			options.onUnfoldDay?.(key)
		}
	}

	function resetDay(): void {
		selectedDay.value = ALL_DAYS
	}

	function closeLightbox(): void {
		lightboxPhotoId.value = null
		lightboxClusterIds.value = null
	}

	function openPhoto(photoId: string): void {
		if (options.canOpenPhotos && !options.canOpenPhotos()) {
			return
		}
		lightboxClusterIds.value = null
		lightboxPhotoId.value = photoId
	}

	function openCluster(photoIds: string[]): void {
		if (options.canOpenPhotos && !options.canOpenPhotos()) {
			return
		}
		const ids = new Set(photoIds)
		const ordered = shownBrowsed.value.filter((photo) => ids.has(photo.id))
		if (ordered.length === 0) {
			return
		}
		lightboxClusterIds.value = ordered.map((photo) => photo.id)
		lightboxPhotoId.value = ordered[0]!.id
	}

	/** Neighbor photo id to show in the lightbox when `photoId` is hidden or removed. */
	function nextPhotoAfter(photoId: string): string | null {
		const index = lightboxPhotos.value.findIndex((photo) => photo.id === photoId)
		return lightboxPhotos.value[index + 1]?.id ?? lightboxPhotos.value[index - 1]?.id ?? null
	}

	function replaceLightboxPhoto(photoId: string, nextId: string | null): void {
		if (lightboxPhotoId.value !== photoId) {
			return
		}
		lightboxPhotoId.value = nextId
		if (nextId === null) {
			lightboxClusterIds.value = null
		}
	}

	return {
		selectedDay,
		activeDay,
		firstDate,
		shownDays,
		shownStops,
		shownBrowsed,
		shownMapPhotos,
		shownRoute,
		selectDay,
		resetDay,
		lightboxPhotoId,
		lightboxPhotos,
		lightboxIndex,
		openPhoto,
		openCluster,
		closeLightbox,
		nextPhotoAfter,
		replaceLightboxPhoto,
	}
}
