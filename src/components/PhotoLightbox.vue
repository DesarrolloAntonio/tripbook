<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { TripRoute } from '../api/types.ts'
import type { LightboxPhoto } from '../models/lightboxPhoto.ts'
import type { TripStop } from '../models/tripStops.ts'

import { generateUrl } from '@nextcloud/router'
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import NcModal from '@nextcloud/vue/components/NcModal'
import CalendarIcon from 'vue-material-design-icons/CalendarClock.vue'
import PreviousIcon from 'vue-material-design-icons/ChevronLeft.vue'
import NextIcon from 'vue-material-design-icons/ChevronRight.vue'
import CloseIcon from 'vue-material-design-icons/Close.vue'
import FocusMapIcon from 'vue-material-design-icons/CrosshairsGps.vue'
import InfoIcon from 'vue-material-design-icons/InformationOutline.vue'
import ZoomOutIcon from 'vue-material-design-icons/MagnifyMinusOutline.vue'
import ZoomInIcon from 'vue-material-design-icons/MagnifyPlusOutline.vue'
import LocationIcon from 'vue-material-design-icons/MapMarkerOutline.vue'
import OpenInNewIcon from 'vue-material-design-icons/OpenInNew.vue'
import PhotoLightboxMinimap from './PhotoLightboxMinimap.vue'
import { tripPhotoPreviewUrl } from '../api/trips.ts'
import { t } from '../l10n.ts'
import { ICON_SIZE } from '../models/ui.ts'
import { formatPhotoDateTime } from '../utils/formatTripDates.ts'
import { googleMapsUrl, openStreetMapUrl } from '../utils/mapLinks.ts'
import { stopTitle } from '../utils/stopLabels.ts'

/** The photo shown; null closes the lightbox. */
const index = defineModel<number | null>('index', { required: true })

const props = defineProps<{
	/** The photos in the order they are browsed. */
	photos: LightboxPhoto[]
	/** Stops of the trip, used to show stop context in the top bar and info panel. */
	stops?: TripStop[]
	/** Trip route, drawn behind the photo pin on the info panel minimap. */
	route?: TripRoute | null
	/** MapLibre style URL for the info panel minimap; omitted when map is disabled. */
	mapStyleUrl?: string
	previewUrl?: (id: string, width: number, height: number) => string
	hideFileLink?: boolean
	/** Hide the metadata info button and drawer (e.g. for place photos without EXIF metadata). */
	hideInfo?: boolean
	/** Optional browser-reachable Immich base URL for "Open in Immich" links on Immich photos. */
	immichPublicUrl?: string | null
}>()

const emit = defineEmits<{
	/** Closes the lightbox and centers the main trip map on the photo's coordinates. */
	focusOnMap: [lat: number, lon: number]
}>()

/** Large enough for full zoom; smaller viewports request a smaller bucket to spare the server. */
const FULL_PREVIEW_SIZE = 2048
const PREVIEW_BUCKETS = [512, 768, 1024, 1280, 1536, FULL_PREVIEW_SIZE] as const
/** Minimum enlargement factor over the fitted size so smaller photos still visibly zoom. */
const ZOOM_FACTOR = 2
const THUMB_SIZE = 128
const THUMB_WINDOW = 10
const PRELOAD_DELAY_MS = 400
const SWIPE_MIN_PX = 48
const SWIPE_MAX_VERTICAL_PX = 80

const showInfo = ref(false)
const zoomed = ref(false)
const chromeHidden = ref(false)
const filmstrip = ref<HTMLElement | null>(null)
const frame = ref<HTMLElement | null>(null)
const imageEl = ref<HTMLImageElement | null>(null)
const loadedThumbs = ref<Set<number>>(new Set())
const zoomFocus = ref<{ x: number, y: number } | null>(null)
const zoomedWidth = ref<number | null>(null)
const pendingZoomScroll = ref(false)
let preloadTimer: ReturnType<typeof setTimeout> | undefined
let thumbObserver: IntersectionObserver | undefined
let touchStartX = 0
let touchStartY = 0

function snapPreviewBucket(pixels: number): number {
	for (const bucket of PREVIEW_BUCKETS) {
		if (pixels <= bucket) {
			return bucket
		}
	}
	return FULL_PREVIEW_SIZE
}

function viewportPreviewSize(): { width: number, height: number } {
	if (typeof window === 'undefined') {
		return { width: 1280, height: 1024 }
	}
	const dpr = Math.min(window.devicePixelRatio || 1, 2)
	const stageWidth = Math.max(320, window.innerWidth - 160)
	const stageHeight = Math.max(320, window.innerHeight - 180)
	return {
		width: snapPreviewBucket(Math.round(stageWidth * dpr)),
		height: snapPreviewBucket(Math.round(stageHeight * dpr)),
	}
}

const previewDimensions = computed(() => {
	if (zoomed.value) {
		return { width: FULL_PREVIEW_SIZE, height: FULL_PREVIEW_SIZE }
	}
	return viewportPreviewSize()
})

const makeUrl = computed(() => props.previewUrl ?? tripPhotoPreviewUrl)
const photo = computed(() => index.value === null ? undefined : props.photos[index.value])
const sourceLink = computed<{ href: string, label: string } | null>(() => {
	if (props.hideFileLink || photo.value === undefined) {
		return null
	}
	if (photo.value.fileId !== null) {
		return { href: generateUrl(`/f/${photo.value.fileId}`), label: t('tripbook', 'Open in Files') }
	}
	if (photo.value.externalSource === 'immich' && photo.value.externalId !== null && photo.value.externalId !== undefined && props.immichPublicUrl) {
		return {
			href: `${props.immichPublicUrl.replace(/\/+$/, '')}/photos/${encodeURIComponent(photo.value.externalId)}`,
			label: t('tripbook', 'Open in Immich'),
		}
	}
	return null
})
const hasPrevious = computed(() => index.value !== null && index.value > 0)
const hasNext = computed(() => index.value !== null && index.value < props.photos.length - 1)
const hasMultiple = computed(() => props.photos.length > 1)
const counterText = computed(() => index.value === null ? '' : `${index.value + 1} / ${props.photos.length}`)
const currentStop = computed(() => {
	const stopId = photo.value?.stopId
	if (stopId === null || stopId === undefined || props.stops === undefined) {
		return null
	}
	return props.stops.find((stop) => stop.stop.id === stopId) ?? null
})
const formattedDate = computed(() => photo.value?.takenAt ? formatPhotoDateTime(photo.value.takenAt) : null)
const hasCoordinates = computed(() => photo.value !== undefined
	&& photo.value.latitude !== null && photo.value.latitude !== undefined
	&& photo.value.longitude !== null && photo.value.longitude !== undefined)
const coordinatesText = computed(() => hasCoordinates.value
	? `${photo.value!.latitude!.toFixed(5)}, ${photo.value!.longitude!.toFixed(5)}`
	: null)
const infoVisible = computed(() => showInfo.value && !props.hideInfo)
const showChrome = computed(() => !chromeHidden.value || infoVisible.value)
const zoomedImageStyle = computed(() => (zoomed.value && zoomedWidth.value !== null
	? { width: `${zoomedWidth.value}px`, height: 'auto' }
	: undefined))

function previous(): void {
	if (hasPrevious.value) {
		index.value = index.value! - 1
	}
}

function next(): void {
	if (hasNext.value) {
		index.value = index.value! + 1
	}
}

function selectPhoto(target: number): void {
	if (target >= 0 && target < props.photos.length) {
		index.value = target
	}
}

function toggleInfo(): void {
	if (props.hideInfo) {
		return
	}
	showInfo.value = !showInfo.value
}

function applyZoomScroll(): void {
	const container = frame.value
	const img = imageEl.value
	const focus = zoomFocus.value
	if (container === null || img === null || focus === null) {
		return
	}
	const maxLeft = Math.max(0, container.scrollWidth - container.clientWidth)
	const maxTop = Math.max(0, container.scrollHeight - container.clientHeight)
	const targetLeft = img.offsetWidth * focus.x - container.clientWidth / 2
	const targetTop = img.offsetHeight * focus.y - container.clientHeight / 2
	container.scrollLeft = Math.max(0, Math.min(targetLeft, maxLeft))
	container.scrollTop = Math.max(0, Math.min(targetTop, maxTop))
	if (img.complete && img.naturalWidth > 0) {
		pendingZoomScroll.value = false
	}
}

async function toggleZoom(event?: MouseEvent): Promise<void> {
	if (zoomed.value) {
		zoomed.value = false
		zoomedWidth.value = null
		pendingZoomScroll.value = false
		zoomFocus.value = null
		return
	}
	let focus = { x: 0.5, y: 0.5 }
	const rect = imageEl.value?.getBoundingClientRect()
	if (event !== undefined && imageEl.value !== null && event.currentTarget === imageEl.value && rect !== undefined && rect.width > 0 && rect.height > 0) {
		focus = {
			x: Math.max(0, Math.min(1, (event.clientX - rect.left) / rect.width)),
			y: Math.max(0, Math.min(1, (event.clientY - rect.top) / rect.height)),
		}
	}
	zoomedWidth.value = imageEl.value !== null && rect !== undefined && rect.width > 0
		? Math.max(imageEl.value.naturalWidth, Math.round(rect.width * ZOOM_FACTOR))
		: null
	zoomFocus.value = focus
	zoomed.value = true
	pendingZoomScroll.value = true
	await nextTick()
	applyZoomScroll()
}

async function onImageLoad(): Promise<void> {
	if (!zoomed.value) {
		return
	}
	if (imageEl.value !== null && zoomedWidth.value !== null && imageEl.value.naturalWidth > zoomedWidth.value) {
		zoomedWidth.value = imageEl.value.naturalWidth
		await nextTick()
	}
	if (pendingZoomScroll.value) {
		applyZoomScroll()
	}
}

function onFrameClick(event: MouseEvent): void {
	if (event.target === frame.value && !zoomed.value) {
		chromeHidden.value = !chromeHidden.value
	}
}

async function focusPhotoOnMap(): Promise<void> {
	if (!hasCoordinates.value || photo.value === undefined) {
		return
	}
	const lat = photo.value.latitude!
	const lon = photo.value.longitude!
	close()
	await nextTick()
	emit('focusOnMap', lat, lon)
}

function close(): void {
	index.value = null
}

function onTouchStart(event: TouchEvent): void {
	const touch = event.touches[0]
	if (touch === undefined) {
		return
	}
	touchStartX = touch.clientX
	touchStartY = touch.clientY
}

function onTouchEnd(event: TouchEvent): void {
	if (zoomed.value) {
		return
	}
	const touch = event.changedTouches[0]
	if (touch === undefined) {
		return
	}
	const dx = touch.clientX - touchStartX
	const dy = Math.abs(touch.clientY - touchStartY)
	if (Math.abs(dx) >= SWIPE_MIN_PX && dy <= SWIPE_MAX_VERTICAL_PX) {
		if (dx < 0) {
			next()
		} else {
			previous()
		}
	}
}

function isEditableTarget(target: EventTarget | null): boolean {
	if (!(target instanceof HTMLElement)) {
		return false
	}
	return target.tagName === 'INPUT' || target.tagName === 'TEXTAREA' || target.isContentEditable
}

function onKey(event: KeyboardEvent): void {
	if (index.value === null || isEditableTarget(event.target)) {
		return
	}
	if (event.key === 'ArrowLeft') {
		previous()
	} else if (event.key === 'ArrowRight') {
		next()
	} else if (event.key === 'Escape') {
		close()
	} else if ((event.key === 'i' || event.key === 'I') && !event.ctrlKey && !event.metaKey && !event.altKey) {
		toggleInfo()
	}
}

function clearPreloadTimer(): void {
	if (preloadTimer !== undefined) {
		clearTimeout(preloadTimer)
		preloadTimer = undefined
	}
}

function schedulePreloadAdjacent(currentIndex: number): void {
	clearPreloadTimer()
	if (typeof Image === 'undefined') {
		return
	}
	const { width, height } = viewportPreviewSize()
	preloadTimer = setTimeout(() => {
		preloadTimer = undefined
		if (index.value !== currentIndex) {
			return
		}
		for (const neighborIndex of [currentIndex - 1, currentIndex + 1]) {
			const neighbor = props.photos[neighborIndex]
			if (neighbor !== undefined) {
				const img = new Image()
				img.src = makeUrl.value(neighbor.id, width, height)
			}
		}
	}, PRELOAD_DELAY_MS)
}

function markThumbWindow(centerIndex: number): void {
	const next = new Set(loadedThumbs.value)
	const start = Math.max(0, centerIndex - THUMB_WINDOW)
	const end = Math.min(props.photos.length - 1, centerIndex + THUMB_WINDOW)
	let changed = false
	for (let i = start; i <= end; i++) {
		if (!next.has(i)) {
			next.add(i)
			changed = true
		}
	}
	if (changed) {
		loadedThumbs.value = next
	}
}

function shouldLoadThumb(itemIndex: number): boolean {
	if (loadedThumbs.value.has(itemIndex)) {
		return true
	}
	return index.value !== null && Math.abs(itemIndex - index.value) <= THUMB_WINDOW
}

function observeFilmstrip(): void {
	thumbObserver?.disconnect()
	thumbObserver = undefined
	if (filmstrip.value === null || typeof IntersectionObserver === 'undefined') {
		return
	}
	thumbObserver = new IntersectionObserver((entries) => {
		const next = new Set(loadedThumbs.value)
		let changed = false
		for (const entry of entries) {
			if (!entry.isIntersecting) {
				continue
			}
			const rawIndex = (entry.target as HTMLElement).dataset.thumbIndex
			const thumbIndex = rawIndex === undefined ? Number.NaN : Number(rawIndex)
			if (!Number.isNaN(thumbIndex) && !next.has(thumbIndex)) {
				next.add(thumbIndex)
				changed = true
				thumbObserver?.unobserve(entry.target)
			}
		}
		if (changed) {
			loadedThumbs.value = next
		}
	}, { root: filmstrip.value, rootMargin: '0px 240px' })
	for (const button of filmstrip.value.querySelectorAll<HTMLElement>('.photo-lightbox__thumb')) {
		thumbObserver.observe(button)
	}
}

watch(() => props.photos, () => {
	loadedThumbs.value = new Set()
	if (index.value !== null) {
		markThumbWindow(index.value)
	}
})

watch(index, async (nextIndex) => {
	zoomed.value = false
	zoomedWidth.value = null
	pendingZoomScroll.value = false
	zoomFocus.value = null
	clearPreloadTimer()
	if (nextIndex === null) {
		chromeHidden.value = false
		thumbObserver?.disconnect()
		thumbObserver = undefined
		return
	}
	markThumbWindow(nextIndex)
	schedulePreloadAdjacent(nextIndex)
	await nextTick()
	observeFilmstrip()
	const activeThumb = filmstrip.value?.querySelector<HTMLElement>('.photo-lightbox__thumb--active')
	activeThumb?.scrollIntoView?.({ behavior: 'smooth', inline: 'center', block: 'nearest' })
}, { immediate: true })

onMounted(() => document.addEventListener('keydown', onKey))
onBeforeUnmount(() => {
	clearPreloadTimer()
	thumbObserver?.disconnect()
	document.removeEventListener('keydown', onKey)
})
</script>

<template>
	<NcModal
		v-if="photo"
		class="photo-lightbox-modal"
		size="full"
		dark
		noClose
		labelId="photo-lightbox-title"
		:closeOnClickOutside="false"
		@close="close">
		<div class="photo-lightbox" :class="{ 'photo-lightbox--chrome-hidden': !showChrome, 'photo-lightbox--info-open': infoVisible }">
			<h2 id="photo-lightbox-title" class="photo-lightbox__sr-only">
				{{ t('tripbook', 'Photo') }}
			</h2>
			<div class="photo-lightbox__main">
				<header class="photo-lightbox__topbar">
					<div class="photo-lightbox__context">
						<span v-if="currentStop" class="photo-lightbox__stop-pill">
							<span class="photo-lightbox__stop-number">{{ currentStop.number }}</span>
							<span class="photo-lightbox__stop-name">{{ stopTitle(currentStop) }}</span>
						</span>
						<span v-if="formattedDate" class="photo-lightbox__date">{{ formattedDate }}</span>
						<span v-if="hasMultiple" class="photo-lightbox__counter">{{ counterText }}</span>
					</div>
					<div class="photo-lightbox__toolbar">
						<button
							type="button"
							class="photo-lightbox__tool"
							:class="{ 'photo-lightbox__tool--active': zoomed }"
							:aria-pressed="zoomed"
							:title="zoomed ? t('tripbook', 'Zoom out') : t('tripbook', 'Zoom in')"
							:aria-label="zoomed ? t('tripbook', 'Zoom out') : t('tripbook', 'Zoom in')"
							@click="toggleZoom()">
							<ZoomOutIcon
								v-if="zoomed"
								:size="ICON_SIZE"
								title=""
								aria-hidden="true" />
							<ZoomInIcon
								v-else
								:size="ICON_SIZE"
								title=""
								aria-hidden="true" />
						</button>
						<button
							v-if="!props.hideInfo"
							type="button"
							class="photo-lightbox__tool"
							:class="{ 'photo-lightbox__tool--active': showInfo }"
							:aria-pressed="showInfo"
							:title="t('tripbook', 'Photo details')"
							:aria-label="t('tripbook', 'Photo details')"
							@click="toggleInfo">
							<InfoIcon :size="ICON_SIZE" title="" aria-hidden="true" />
						</button>
						<a
							v-if="sourceLink"
							class="photo-lightbox__tool photo-lightbox__file"
							:href="sourceLink.href"
							target="_blank"
							rel="noopener"
							:title="sourceLink.label"
							:aria-label="sourceLink.label">
							<OpenInNewIcon :size="ICON_SIZE" title="" aria-hidden="true" />
						</a>
					</div>
					<div class="photo-lightbox__topbar-end">
						<button
							type="button"
							class="photo-lightbox__tool photo-lightbox__close"
							:title="t('tripbook', 'Close')"
							:aria-label="t('tripbook', 'Close')"
							@click="close">
							<CloseIcon :size="ICON_SIZE" title="" aria-hidden="true" />
						</button>
					</div>
				</header>

				<div
					class="photo-lightbox__stage"
					@touchstart.passive="onTouchStart"
					@touchend.passive="onTouchEnd">
					<button
						v-if="hasMultiple"
						type="button"
						class="photo-lightbox__nav photo-lightbox__previous"
						:disabled="!hasPrevious"
						:title="t('tripbook', 'Previous photo')"
						:aria-label="t('tripbook', 'Previous photo')"
						@click="previous">
						<PreviousIcon :size="40" title="" aria-hidden="true" />
					</button>

					<div
						ref="frame"
						class="photo-lightbox__frame"
						:class="{ 'photo-lightbox__frame--zoomed': zoomed }"
						@click="onFrameClick">
						<img
							ref="imageEl"
							class="photo-lightbox__image"
							:class="{ 'photo-lightbox__image--zoomed': zoomed }"
							:style="zoomedImageStyle"
							:src="makeUrl(photo.id, previewDimensions.width, previewDimensions.height)"
							:alt="photo.caption ?? ''"
							@load="onImageLoad"
							@click="toggleZoom($event)">
					</div>

					<button
						v-if="hasMultiple"
						type="button"
						class="photo-lightbox__nav photo-lightbox__next"
						:disabled="!hasNext"
						:title="t('tripbook', 'Next photo')"
						:aria-label="t('tripbook', 'Next photo')"
						@click="next">
						<NextIcon :size="40" title="" aria-hidden="true" />
					</button>
				</div>

				<footer v-if="hasMultiple || $slots.actions || photo.caption || photo.attribution" class="photo-lightbox__dock">
					<div v-if="photo.caption || photo.attribution" class="photo-lightbox__caption">
						<p v-if="photo.caption" class="photo-lightbox__caption-text">
							{{ photo.caption }}
						</p>
						<p v-if="photo.attribution" class="photo-lightbox__attribution">
							<a
								v-if="photo.sourceUrl"
								:href="photo.sourceUrl"
								target="_blank"
								rel="noopener noreferrer">{{ photo.attribution }}</a>
							<template v-else>
								{{ photo.attribution }}
							</template>
						</p>
					</div>
					<div v-if="$slots.actions" class="photo-lightbox__actions">
						<!-- What the page offers to do with the photo on screen. -->
						<slot name="actions" :photo="photo" />
					</div>
					<div
						v-if="hasMultiple"
						ref="filmstrip"
						class="photo-lightbox__filmstrip"
						role="listbox"
						:aria-label="t('tripbook', 'Photos')">
						<button
							v-for="(item, itemIndex) in props.photos"
							:key="item.id"
							type="button"
							role="option"
							class="photo-lightbox__thumb"
							:class="{ 'photo-lightbox__thumb--active': itemIndex === index }"
							:data-thumb-index="itemIndex"
							:aria-selected="itemIndex === index"
							:aria-label="t('tripbook', 'Photo {number}', { number: itemIndex + 1 })"
							@click="selectPhoto(itemIndex)">
							<img
								v-if="shouldLoadThumb(itemIndex)"
								:src="makeUrl(item.id, THUMB_SIZE, THUMB_SIZE)"
								alt=""
								width="52"
								height="52"
								loading="lazy"
								decoding="async">
						</button>
					</div>
				</footer>
			</div>

			<aside v-if="infoVisible" class="photo-lightbox__info" :aria-label="t('tripbook', 'Photo details')">
				<header class="photo-lightbox__info-header">
					<h3>{{ t('tripbook', 'Photo details') }}</h3>
					<button
						type="button"
						class="photo-lightbox__info-close"
						:title="t('tripbook', 'Close photo details')"
						:aria-label="t('tripbook', 'Close photo details')"
						@click="showInfo = false">
						<CloseIcon :size="ICON_SIZE" title="" aria-hidden="true" />
					</button>
				</header>

				<div class="photo-lightbox__info-body">
					<section v-if="hasCoordinates && props.mapStyleUrl" class="photo-lightbox__info-map">
						<PhotoLightboxMinimap
							:latitude="photo.latitude!"
							:longitude="photo.longitude!"
							:styleUrl="props.mapStyleUrl"
							:route="props.route" />
						<div class="photo-lightbox__map-actions">
							<button type="button" class="photo-lightbox__map-focus" @click="focusPhotoOnMap">
								<FocusMapIcon :size="16" title="" aria-hidden="true" />
								{{ t('tripbook', 'Show on map') }}
							</button>
							<a
								class="photo-lightbox__map-link"
								:href="openStreetMapUrl(photo.latitude!, photo.longitude!)"
								target="_blank"
								rel="noopener">
								OpenStreetMap
							</a>
							<a
								class="photo-lightbox__map-link"
								:href="googleMapsUrl(photo.latitude!, photo.longitude!)"
								target="_blank"
								rel="noopener">
								Google Maps
							</a>
						</div>
					</section>

					<dl class="photo-lightbox__meta">
						<div class="photo-lightbox__meta-row">
							<dt>
								<CalendarIcon :size="16" title="" aria-hidden="true" />
								{{ t('tripbook', 'Taken') }}
							</dt>
							<dd>{{ formattedDate ?? t('tripbook', 'No date') }}</dd>
						</div>

						<div v-if="currentStop" class="photo-lightbox__meta-row">
							<dt>
								<span class="photo-lightbox__stop-number">{{ currentStop.number }}</span>
								{{ t('tripbook', 'Stop') }}
							</dt>
							<dd>
								<strong>{{ stopTitle(currentStop) }}</strong>
								<p v-if="currentStop.stop.note" class="photo-lightbox__stop-note">
									{{ currentStop.stop.note }}
								</p>
							</dd>
						</div>

						<div class="photo-lightbox__meta-row">
							<dt>
								<LocationIcon :size="16" title="" aria-hidden="true" />
								{{ t('tripbook', 'Location') }}
							</dt>
							<dd>{{ coordinatesText ?? t('tripbook', 'No location') }}</dd>
						</div>
					</dl>

					<a
						v-if="sourceLink"
						class="photo-lightbox__info-file"
						:href="sourceLink.href"
						target="_blank"
						rel="noopener">
						<OpenInNewIcon :size="16" title="" aria-hidden="true" />
						{{ sourceLink.label }}
					</a>
				</div>
			</aside>
		</div>
	</NcModal>
</template>

<style scoped lang="scss">
.photo-lightbox {
	position: relative;
	display: flex;
	width: 100%;
	height: 100%;
	background: #0d0e11;
	color: #f5f5f7;
	overflow: hidden;

	&__sr-only {
		position: absolute;
		width: 1px;
		height: 1px;
		margin: -1px;
		padding: 0;
		border: 0;
		overflow: hidden;
		clip-path: inset(50%);
		white-space: nowrap;
	}

	&__main {
		position: relative;
		display: flex;
		flex: 1;
		flex-direction: column;
		min-width: 0;
		height: 100%;
	}

	&__topbar {
		position: relative;
		z-index: 4;
		display: grid;
		flex-shrink: 0;
		grid-template-columns: 1fr auto 1fr;
		align-items: center;
		gap: calc(var(--default-grid-baseline) * 3);
		min-height: 60px;
		padding: calc(var(--default-grid-baseline) * 3) calc(var(--default-grid-baseline) * 4);
		border-bottom: 1px solid rgb(255 255 255 / 8%);
		background: rgb(16 17 22 / 94%);
		transition: background 0.2s ease, border-color 0.2s ease;
	}

	&__context {
		display: flex;
		flex-wrap: wrap;
		align-items: center;
		justify-self: start;
		gap: calc(var(--default-grid-baseline) * 2);
		min-width: 0;
		font-size: var(--default-font-size);
		transition: opacity 0.2s ease;
	}

	&__stop-pill {
		display: inline-flex;
		align-items: center;
		gap: calc(var(--default-grid-baseline) * 1.5);
		max-width: 100%;
		font-weight: 600;
	}

	&__stop-number {
		display: inline-flex;
		align-items: center;
		justify-content: center;
		flex-shrink: 0;
		min-width: 22px;
		height: 22px;
		padding: 0 6px;
		border-radius: var(--border-radius-pill);
		background: var(--color-primary-element);
		color: var(--color-primary-element-text);
		font-size: var(--font-size-small);
		font-weight: bold;
	}

	&__stop-name {
		overflow: hidden;
		text-overflow: ellipsis;
		white-space: nowrap;
	}

	&__date {
		color: rgb(255 255 255 / 78%);
		font-size: var(--font-size-small);
	}

	&__counter {
		padding: 2px 8px;
		border-radius: var(--border-radius-pill);
		background: rgb(255 255 255 / 14%);
		color: rgb(255 255 255 / 92%);
		font-size: var(--font-size-small);
		font-variant-numeric: tabular-nums;
	}

	&__toolbar {
		display: flex;
		align-items: center;
		justify-self: center;
		flex-shrink: 0;
		gap: calc(var(--default-grid-baseline) * 2);
		transition: opacity 0.2s ease;
	}

	&__topbar-end {
		display: flex;
		align-items: center;
		justify-self: end;
		flex-shrink: 0;
	}

	&__tool {
		display: inline-flex;
		align-items: center;
		justify-content: center;
		width: 40px;
		height: 40px;
		padding: 0;
		border: 1px solid rgb(255 255 255 / 24%);
		border-radius: 50%;
		background: rgb(255 255 255 / 12%);
		color: #fff;
		text-decoration: none;
		cursor: pointer;
		transition: background 0.15s ease, border-color 0.15s ease;

		&:focus {
			border-color: rgb(255 255 255 / 24%);
			background: rgb(255 255 255 / 12%);
			color: #fff;
			outline: none;
			box-shadow: none;
		}

		&:hover {
			border-color: rgb(255 255 255 / 45%);
			background: rgb(255 255 255 / 24%);
		}

		&:focus-visible {
			outline: 2px solid #fff;
			outline-offset: 2px;
		}

		&--active,
		&--active:focus {
			border-color: var(--color-primary-element);
			background: var(--color-primary-element);
			color: var(--color-primary-element-text);
		}
	}

	&__stage {
		position: relative;
		display: flex;
		flex: 1;
		align-items: center;
		gap: calc(var(--default-grid-baseline) * 3);
		min-height: 0;
		padding: calc(var(--default-grid-baseline) * 3) calc(var(--default-grid-baseline) * 4);
		overflow: hidden;
	}

	&__frame {
		display: flex;
		flex: 1;
		align-items: center;
		justify-content: center;
		min-width: 0;
		height: 100%;
		overflow: hidden;

		&--zoomed {
			overflow: auto;
			align-items: flex-start;
			justify-content: flex-start;
		}
	}

	&__image {
		max-width: 100%;
		max-height: 100%;
		object-fit: contain;
		user-select: none;
		cursor: zoom-in;
		transition: transform 0.2s ease;

		&--zoomed {
			max-width: none;
			max-height: none;
			margin: auto;
			cursor: zoom-out;
		}
	}

	&__nav {
		display: inline-flex;
		align-items: center;
		justify-content: center;
		flex-shrink: 0;
		width: 56px;
		height: 56px;
		padding: 0;
		border: 1.5px solid rgb(255 255 255 / 34%);
		border-radius: 50%;
		background: rgb(255 255 255 / 16%);
		color: #fff;
		box-shadow: 0 4px 14px rgb(0 0 0 / 45%);
		cursor: pointer;
		transition: opacity 0.2s ease, background 0.15s ease, transform 0.15s ease, border-color 0.15s ease;

		&:focus {
			background: rgb(255 255 255 / 16%);
			color: #fff;
			outline: none;
			box-shadow: 0 4px 14px rgb(0 0 0 / 45%);
		}

		&:hover:not(:disabled) {
			border-color: rgb(255 255 255 / 72%);
			background: rgb(255 255 255 / 30%);
			transform: scale(1.06);
		}

		&:focus-visible {
			outline: 2px solid #fff;
			outline-offset: 2px;
		}

		&:disabled {
			opacity: 0.24;
			cursor: default;
		}
	}

	&__dock {
		position: relative;
		z-index: 4;
		display: flex;
		flex-shrink: 0;
		flex-direction: column;
		align-items: center;
		gap: calc(var(--default-grid-baseline) * 2.5);
		padding: calc(var(--default-grid-baseline) * 2.5) calc(var(--default-grid-baseline) * 4) calc(var(--default-grid-baseline) * 3);
		border-top: 1px solid rgb(255 255 255 / 8%);
		background: rgb(16 17 22 / 94%);
		transition: opacity 0.2s ease;
	}

	&__caption {
		display: flex;
		flex-direction: column;
		align-items: center;
		gap: 2px;
		max-width: 72ch;
		text-align: center;
	}

	&__caption-text {
		margin: 0;
		color: #f5f5f7;
		font-size: var(--default-font-size);
		overflow-wrap: anywhere;
	}

	&__attribution {
		margin: 0;
		color: rgb(255 255 255 / 72%);
		font-size: var(--font-size-small);
		overflow-wrap: anywhere;

		a {
			color: inherit;
			text-decoration: underline;

			&:hover {
				color: #fff;
			}
		}
	}

	&__actions {
		display: flex;
		flex-wrap: wrap;
		justify-content: center;
		max-width: 100%;
	}

	&__filmstrip {
		display: flex;
		align-items: center;
		gap: 8px;
		max-width: 100%;
		padding: 4px 6px;
		overflow-x: auto;
		scrollbar-width: thin;
	}

	&__thumb {
		position: relative;
		flex-shrink: 0;
		width: 52px;
		height: 52px;
		padding: 0;
		border: 2px solid transparent;
		border-radius: var(--border-radius-element);
		background: rgb(255 255 255 / 8%);
		overflow: hidden;
		opacity: 0.62;
		cursor: pointer;
		transition: opacity 0.15s ease, transform 0.15s ease, border-color 0.15s ease;

		&:hover {
			opacity: 0.9;
		}

		&--active {
			border-color: #fff;
			opacity: 1;
			transform: scale(1.08);
		}

		img {
			display: block;
			width: 100%;
			height: 100%;
			object-fit: cover;
		}
	}

	&--chrome-hidden &__topbar {
		border-bottom-color: transparent;
		background: transparent;
	}

	&--chrome-hidden &__context,
	&--chrome-hidden &__toolbar,
	&--chrome-hidden &__dock,
	&--chrome-hidden &__nav {
		opacity: 0;
		pointer-events: none;
	}

	&--chrome-hidden &__close {
		opacity: 0.72;

		&:hover {
			opacity: 1;
		}
	}

	&__info {
		display: flex;
		flex-shrink: 0;
		flex-direction: column;
		width: 340px;
		max-width: 100%;
		height: 100%;
		border-inline-start: 1px solid rgb(255 255 255 / 12%);
		background: #17191e;
		color: #f0f2f5;
		z-index: 5;
	}

	&__info-header {
		display: flex;
		align-items: center;
		justify-content: space-between;
		padding: calc(var(--default-grid-baseline) * 3) calc(var(--default-grid-baseline) * 4);
		border-bottom: 1px solid rgb(255 255 255 / 10%);

		h3 {
			margin: 0;
			color: #f5f5f7;
			font-size: var(--default-font-size);
			font-weight: 600;
		}
	}

	&__info-close {
		display: inline-flex;
		align-items: center;
		justify-content: center;
		width: 32px;
		height: 32px;
		padding: 0;
		border: none;
		border-radius: 50%;
		background: transparent;
		color: rgb(255 255 255 / 78%);
		cursor: pointer;

		&:focus {
			background: transparent;
			color: rgb(255 255 255 / 78%);
			outline: none;
			box-shadow: none;
		}

		&:hover {
			background: rgb(255 255 255 / 12%);
			color: #fff;
		}

		&:focus-visible {
			outline: 2px solid #fff;
			outline-offset: 2px;
		}
	}

	&__info-body {
		display: flex;
		flex: 1;
		flex-direction: column;
		gap: calc(var(--default-grid-baseline) * 4);
		padding: calc(var(--default-grid-baseline) * 4);
		overflow-y: auto;
	}

	&__info-map {
		display: flex;
		flex-direction: column;
		gap: calc(var(--default-grid-baseline) * 2);
	}

	&__map-actions {
		display: flex;
		flex-wrap: wrap;
		align-items: center;
		gap: calc(var(--default-grid-baseline) * 2);
	}

	&__map-focus {
		display: inline-flex;
		align-items: center;
		gap: 6px;
		padding: 5px 12px;
		border: none;
		border-radius: var(--border-radius-pill);
		background: var(--color-primary-element);
		color: var(--color-primary-element-text);
		font: inherit;
		font-size: var(--font-size-small);
		font-weight: 600;
		cursor: pointer;

		&:hover {
			opacity: 0.92;
		}
	}

	&__map-link {
		color: rgb(255 255 255 / 78%);
		font-size: var(--font-size-small);
		text-decoration: underline;

		&:hover {
			color: #fff;
		}
	}

	&__meta {
		display: flex;
		flex-direction: column;
		gap: calc(var(--default-grid-baseline) * 3);
		margin: 0;
	}

	&__meta-row {
		display: flex;
		flex-direction: column;
		gap: 4px;

		dt {
			display: inline-flex;
			align-items: center;
			gap: 6px;
			color: rgb(255 255 255 / 62%);
			font-size: var(--font-size-small);
		}

		dd {
			margin: 0;
			color: #f5f5f7;
			overflow-wrap: anywhere;

			strong {
				color: inherit;
			}
		}
	}

	&__stop-note {
		margin: 6px 0 0;
		color: rgb(255 255 255 / 78%);
		font-size: var(--font-size-small);
		white-space: pre-wrap;
	}

	&__info-file {
		display: inline-flex;
		align-items: center;
		gap: 6px;
		align-self: flex-start;
		color: #fff;
		font-size: var(--font-size-small);
		text-decoration: underline;
	}
}

@media (width <= 768px) {
	.photo-lightbox {
		flex-direction: column;

		&__topbar {
			grid-template-columns: 1fr auto auto;
			gap: calc(var(--default-grid-baseline) * 2);
			min-height: 48px;
			padding: calc(var(--default-grid-baseline) * 1.5) calc(var(--default-grid-baseline) * 2.5);
		}

		&__context {
			flex-wrap: nowrap;
			overflow: hidden;
			gap: calc(var(--default-grid-baseline) * 1.5);
		}

		&__date {
			display: none;
		}

		&__toolbar {
			gap: calc(var(--default-grid-baseline) * 1.5);
		}

		&__tool {
			width: 36px;
			height: 36px;
		}

		&__stage {
			gap: calc(var(--default-grid-baseline) * 1.5);
			padding: calc(var(--default-grid-baseline) * 1.5);
		}

		&__nav {
			width: 44px;
			height: 44px;
		}

		&__dock {
			gap: calc(var(--default-grid-baseline) * 1.5);
			padding: calc(var(--default-grid-baseline) * 1.5) calc(var(--default-grid-baseline) * 2.5) calc(var(--default-grid-baseline) * 2);
		}

		&__actions {
			flex-wrap: nowrap;
			justify-content: flex-start;
			width: 100%;
			overflow-x: auto;
			scrollbar-width: none;
		}

		&__thumb {
			width: 42px;
			height: 42px;
		}

		&--info-open &__main {
			flex: 0 0 38%;
			height: 38%;
		}

		&--info-open &__dock,
		&--info-open &__nav {
			display: none;
		}

		&__info {
			position: static;
			flex: 1 1 62%;
			width: 100%;
			height: 62%;
			border-inline-start: none;
			border-top: 1px solid rgb(255 255 255 / 16%);
			border-radius: var(--border-radius-large) var(--border-radius-large) 0 0;
		}

		&__info-header {
			padding-inline-end: calc(var(--default-grid-baseline) * 4);
		}
	}
}

@media (width <= 600px) {
	.photo-lightbox {
		&__stage {
			gap: 0;
			padding: calc(var(--default-grid-baseline) * 1.5) 0;
		}

		&__nav {
			position: absolute;
			top: 50%;
			z-index: 3;
			width: 40px;
			height: 40px;
			border-color: rgb(255 255 255 / 26%);
			background: rgb(16 17 22 / 55%);
			transform: translateY(-50%);

			:deep(svg) {
				width: 28px;
				height: 28px;
			}

			&:focus {
				background: rgb(16 17 22 / 55%);
			}

			&:hover:not(:disabled) {
				background: rgb(16 17 22 / 78%);
				transform: translateY(-50%) scale(1.06);
			}

			&:disabled {
				opacity: 0;
				pointer-events: none;
			}
		}

		&__previous {
			inset-inline-start: calc(var(--default-grid-baseline) * 2);
		}

		&__next {
			inset-inline-end: calc(var(--default-grid-baseline) * 2);
		}
	}
}
</style>

<style lang="scss">
.photo-lightbox-modal {
	background-color: #0d0e11;

	.modal-wrapper--full > .modal-container {
		top: 0;
		height: 100%;
		background-color: #0d0e11;
	}
}
</style>
