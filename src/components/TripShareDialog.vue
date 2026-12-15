<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { TripPhoto, TripShare, TripShareOptions } from '../api/types.ts'
import type { TripStop } from '../models/tripStops.ts'
import type { LatLon } from '../utils/geo.ts'

import { showInfo, showSuccess } from '@nextcloud/dialogs'
import { computed, onMounted, reactive, ref } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import CopyIcon from 'vue-material-design-icons/ContentCopy.vue'
import OpenIcon from 'vue-material-design-icons/OpenInNew.vue'
import RefreshIcon from 'vue-material-design-icons/Refresh.vue'
import RevokeIcon from 'vue-material-design-icons/TrashCanOutline.vue'
import { createTripShare, deleteTripShare, getTripShare, updateTripShare } from '../api/trips.ts'
import { useEscapeToClose } from '../composables/useEscapeToClose.ts'
import { n, t } from '../l10n.ts'
import { ICON_SIZE } from '../models/ui.ts'
import { reportError } from '../reportError.ts'
import { copyToClipboard, isApplePlatform } from '../utils/copyText.ts'
import { distanceInMeters } from '../utils/geo.ts'

const open = defineModel<boolean>('open', { required: true })

const props = defineProps<{
	tripId: string
	home?: LatLon | null
	homeSet?: boolean
	stops?: TripStop[]
	photos?: TripPhoto[]
}>()

const HOME_PRIVACY_RADIUS_METERS = 1000

useEscapeToClose(open)

type ToggleKey = keyof Required<TripShareOptions>

const loading = ref(true)
const saving = ref(false)
const confirmingRevoke = ref(false)
const share = ref<TripShare | null>(null)
const urlInput = ref<HTMLInputElement | null>(null)
const draft = reactive<Required<TripShareOptions>>({
	showMap: true,
	showFigures: true,
	showDays: true,
	showNotes: false,
	showPhotos: true,
})

const toggleLabels = computed<Array<{ key: ToggleKey, label: string }>>(() => [
	{ key: 'showMap', label: t('tripbook', 'Show map and route') },
	{ key: 'showFigures', label: t('tripbook', 'Show trip figures') },
	{ key: 'showDays', label: t('tripbook', 'Show day-by-day timeline') },
	{ key: 'showNotes', label: t('tripbook', 'Show notes') },
	{ key: 'showPhotos', label: t('tripbook', 'Show photos') },
])

const buttons = computed(() => [{ label: t('tripbook', 'Close') }])

const homePrivacy = computed<{ type: 'info' | 'warning', text: string } | null>(() => {
	if (props.homeSet === undefined) {
		return null
	}
	if (!props.homeSet) {
		return {
			type: 'warning',
			text: t('tripbook', 'No home location is set in Settings. Locations near your home will not be hidden from public links.'),
		}
	}
	const home = props.home ?? null
	if (home === null) {
		return {
			type: 'info',
			text: t('tripbook', 'Home privacy (1 km radius): stops and photos within 1 km of your configured home are excluded automatically.'),
		}
	}
	const stopPositions = new Map<string, LatLon>()
	let hiddenStops = 0
	for (const stop of props.stops ?? []) {
		if (stop.position !== null) {
			stopPositions.set(stop.stop.id, stop.position)
			if (distanceInMeters(home, stop.position) <= HOME_PRIVACY_RADIUS_METERS) {
				hiddenStops++
			}
		}
	}
	let hiddenPhotos = 0
	for (const photo of props.photos ?? []) {
		if (photo.hidden) {
			continue
		}
		const point: LatLon | null = photo.latitude !== null && photo.longitude !== null
			? { lat: photo.latitude, lon: photo.longitude }
			: (photo.stopId === null ? null : (stopPositions.get(photo.stopId) ?? null))
		if (point !== null && distanceInMeters(home, point) <= HOME_PRIVACY_RADIUS_METERS) {
			hiddenPhotos++
		}
	}
	if (hiddenStops === 0 && hiddenPhotos === 0) {
		return {
			type: 'info',
			text: t('tripbook', 'Home privacy (1 km radius): no stops or photos in this trip fall within 1 km of your configured home.'),
		}
	}
	return {
		type: 'info',
		text: t('tripbook', 'Home privacy (1 km radius): {stops} and {photos} near your home will be excluded from this link.', {
			stops: n('tripbook', '%n stop', '%n stops', hiddenStops),
			photos: n('tripbook', '%n photo', '%n photos', hiddenPhotos),
		}),
	}
})

onMounted(async () => {
	try {
		share.value = await getTripShare(props.tripId)
		if (share.value !== null) {
			syncDraft(share.value)
		}
	} catch (error) {
		reportError(t('tripbook', 'Could not load the share settings'), error)
	} finally {
		loading.value = false
	}
})

function syncDraft(current: TripShare): void {
	draft.showMap = current.showMap
	draft.showFigures = current.showFigures
	draft.showDays = current.showDays
	draft.showNotes = current.showNotes
	draft.showPhotos = current.showPhotos
}

async function createLink(): Promise<void> {
	saving.value = true
	try {
		share.value = await createTripShare(props.tripId, { ...draft })
		syncDraft(share.value)
		showSuccess(t('tripbook', 'Public link created'))
	} catch (error) {
		reportError(t('tripbook', 'Could not create the public link'), error)
	} finally {
		saving.value = false
	}
}

async function toggleOption(key: ToggleKey, checked: boolean): Promise<void> {
	draft[key] = checked
	if (share.value === null) {
		return
	}
	saving.value = true
	try {
		share.value = await updateTripShare(props.tripId, { [key]: checked })
		syncDraft(share.value)
	} catch (error) {
		syncDraft(share.value)
		reportError(t('tripbook', 'Could not update the share settings'), error)
	} finally {
		saving.value = false
	}
}

async function regenerateLink(): Promise<void> {
	saving.value = true
	try {
		share.value = await updateTripShare(props.tripId, { regenerate: true })
		showSuccess(t('tripbook', 'New public link created'))
	} catch (error) {
		reportError(t('tripbook', 'Could not create a new public link'), error)
	} finally {
		saving.value = false
	}
}

async function revokeLink(): Promise<void> {
	saving.value = true
	try {
		await deleteTripShare(props.tripId)
		share.value = null
		draft.showMap = true
		draft.showFigures = true
		draft.showDays = true
		draft.showNotes = false
		draft.showPhotos = true
		confirmingRevoke.value = false
		showSuccess(t('tripbook', 'Public link revoked'))
	} catch (error) {
		reportError(t('tripbook', 'Could not revoke the public link'), error)
	} finally {
		saving.value = false
	}
}

async function copyLink(): Promise<void> {
	if (share.value === null) {
		return
	}
	const copied = await copyToClipboard(share.value.url, urlInput.value)
	if (copied) {
		showSuccess(t('tripbook', 'Link copied'))
	} else {
		showInfo(isApplePlatform()
			? t('tripbook', 'Press ⌘C to copy the selected link')
			: t('tripbook', 'Press Ctrl+C to copy the selected link'))
	}
}
</script>

<template>
	<NcDialog
		v-model:open="open"
		:name="t('tripbook', 'Share trip')"
		:buttons="buttons">
		<div class="trip-share">
			<NcLoadingIcon v-if="loading" />
			<template v-else>
				<p class="trip-share__hint">
					{{ t('tripbook', 'Anyone with the link can view a read-only copy of this trip. Hidden photos and locations near your home are never shared.') }}
				</p>
				<NcNoteCard v-if="homePrivacy !== null" :type="homePrivacy.type">
					{{ homePrivacy.text }}
				</NcNoteCard>
				<div v-if="share" class="trip-share__url-row">
					<input
						ref="urlInput"
						class="trip-share__url"
						type="text"
						readonly
						:value="share.url"
						:aria-label="t('tripbook', 'Public link')"
						@focus="($event.target as HTMLInputElement).select()">
					<NcButton
						variant="primary"
						:aria-label="t('tripbook', 'Copy link')"
						@click="copyLink">
						<template #icon>
							<CopyIcon :size="ICON_SIZE" />
						</template>
						{{ t('tripbook', 'Copy') }}
					</NcButton>
					<NcButton
						:href="share.url"
						target="_blank"
						rel="noopener"
						variant="secondary"
						:aria-label="t('tripbook', 'Open public link')">
						<template #icon>
							<OpenIcon :size="ICON_SIZE" />
						</template>
					</NcButton>
				</div>
				<fieldset class="trip-share__options">
					<legend>{{ t('tripbook', 'What visitors can see') }}</legend>
					<NcCheckboxRadioSwitch
						v-for="item in toggleLabels"
						:key="item.key"
						type="switch"
						:modelValue="draft[item.key]"
						:disabled="saving"
						@update:modelValue="toggleOption(item.key, Boolean($event))">
						{{ item.label }}
					</NcCheckboxRadioSwitch>
				</fieldset>
				<div v-if="share && confirmingRevoke" class="trip-share__confirm-revoke">
					<p class="trip-share__hint">
						{{ t('tripbook', 'Revoke this public link? Anyone using it will lose access.') }}
					</p>
					<div class="trip-share__manage">
						<NcButton variant="tertiary" :disabled="saving" @click="confirmingRevoke = false">
							{{ t('tripbook', 'Cancel') }}
						</NcButton>
						<NcButton variant="error" :disabled="saving" @click="revokeLink">
							<template #icon>
								<RevokeIcon :size="ICON_SIZE" />
							</template>
							{{ t('tripbook', 'Stop sharing') }}
						</NcButton>
					</div>
				</div>
				<div v-else-if="share" class="trip-share__manage">
					<NcButton variant="secondary" :disabled="saving" @click="regenerateLink">
						<template #icon>
							<RefreshIcon :size="ICON_SIZE" />
						</template>
						{{ t('tripbook', 'New link') }}
					</NcButton>
					<NcButton variant="error" :disabled="saving" @click="confirmingRevoke = true">
						<template #icon>
							<RevokeIcon :size="ICON_SIZE" />
						</template>
						{{ t('tripbook', 'Stop sharing') }}
					</NcButton>
				</div>
				<div v-else class="trip-share__create">
					<NcButton variant="primary" :disabled="saving" @click="createLink">
						{{ t('tripbook', 'Create public link') }}
					</NcButton>
				</div>
			</template>
		</div>
	</NcDialog>
</template>

<style scoped lang="scss">
.trip-share {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 4);
	padding-bottom: calc(var(--default-grid-baseline) * 2);

	&__hint {
		margin: 0;
		color: var(--color-text-maxcontrast);
	}

	&__url-row {
		display: flex;
		flex-wrap: wrap;
		gap: calc(var(--default-grid-baseline) * 2);
		align-items: center;
	}

	&__url {
		flex: 1 1 200px;
		min-width: 0;
		min-height: var(--default-clickable-area);
		padding: var(--default-grid-baseline) calc(var(--default-grid-baseline) * 2);
		border: 2px solid var(--color-border-maxcontrast);
		border-radius: var(--border-radius-element);
		background: var(--color-background-hover);
		color: var(--color-main-text);
	}

	&__options {
		display: flex;
		flex-direction: column;
		gap: calc(var(--default-grid-baseline) * 2);
	}

	&__confirm-revoke {
		display: flex;
		flex-direction: column;
		gap: calc(var(--default-grid-baseline) * 2);
	}

	&__manage,
	&__create {
		display: flex;
		flex-wrap: wrap;
		gap: calc(var(--default-grid-baseline) * 2);
	}
}
</style>
