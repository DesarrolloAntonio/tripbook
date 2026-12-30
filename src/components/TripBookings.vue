<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { Component } from 'vue'
import type { BookingKind, TripBooking, TripBookingFields } from '../api/types.ts'

import { showSuccess } from '@nextcloud/dialogs'
import { generateUrl } from '@nextcloud/router'
import { computed, ref, watch } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import FlightIcon from 'vue-material-design-icons/Airplane.vue'
import LodgingIcon from 'vue-material-design-icons/BedOutline.vue'
import OtherIcon from 'vue-material-design-icons/BookmarkOutline.vue'
import BusIcon from 'vue-material-design-icons/Bus.vue'
import CalendarExportIcon from 'vue-material-design-icons/CalendarExportOutline.vue'
import CarIcon from 'vue-material-design-icons/Car.vue'
import CollapseIcon from 'vue-material-design-icons/ChevronDown.vue'
import ExpandIcon from 'vue-material-design-icons/ChevronRight.vue'
import CopyIcon from 'vue-material-design-icons/ContentCopy.vue'
import FerryIcon from 'vue-material-design-icons/Ferry.vue'
import FileIcon from 'vue-material-design-icons/FileDocumentOutline.vue'
import OpenInNewIcon from 'vue-material-design-icons/OpenInNew.vue'
import EditIcon from 'vue-material-design-icons/PencilOutline.vue'
import PlusIcon from 'vue-material-design-icons/Plus.vue'
import TicketIcon from 'vue-material-design-icons/TicketConfirmationOutline.vue'
import TrainIcon from 'vue-material-design-icons/Train.vue'
import DeleteIcon from 'vue-material-design-icons/TrashCanOutline.vue'
import BookingDialog from './BookingDialog.vue'
import { createBooking, deleteBooking, listBookings, updateBooking, uploadBookingAttachment } from '../api/bookings.ts'
import { tripIcsUrl } from '../api/trips.ts'
import { t } from '../l10n.ts'
import { ICON_SIZE } from '../models/ui.ts'
import { reportError } from '../reportError.ts'
import { copyToClipboard } from '../utils/copyText.ts'

const props = defineProps<{
	tripId: string
	defaultStartDate?: string | null
	printing?: boolean
}>()

const bookings = ref<TripBooking[]>([])
const expanded = ref(false)
const loaded = ref(false)
const dialogOpen = ref(false)
const editing = ref<TripBooking | null>(null)
const saving = ref(false)

const KIND_ICONS: Record<BookingKind, Component> = {
	lodging: LodgingIcon,
	flight: FlightIcon,
	train: TrainIcon,
	car: CarIcon,
	bus: BusIcon,
	ferry: FerryIcon,
	activity: TicketIcon,
	other: OtherIcon,
}

const totalCount = computed(() => bookings.value.length)

function kindLabel(kind: BookingKind): string {
	switch (kind) {
		case 'lodging': return t('tripbook', 'Lodging')
		case 'flight': return t('tripbook', 'Flight')
		case 'train': return t('tripbook', 'Train')
		case 'car': return t('tripbook', 'Car rental')
		case 'bus': return t('tripbook', 'Bus')
		case 'ferry': return t('tripbook', 'Ferry')
		case 'activity': return t('tripbook', 'Activity / ticket')
		default: return t('tripbook', 'Other')
	}
}

function formatDateTime(date: string | null, time: string | null): string | null {
	if (date === null && time === null) {
		return null
	}
	if (date !== null && time !== null) {
		return `${date} ${time}`
	}
	return date ?? time
}

function scheduleSummary(booking: TripBooking): string | null {
	const start = formatDateTime(booking.startDate, booking.startTime)
	const end = formatDateTime(booking.endDate, booking.endTime)
	if (start !== null && end !== null) {
		return `${start} → ${end}`
	}
	return start ?? end
}

function locationSummary(booking: TripBooking): string | null {
	if (booking.location && booking.endLocation) {
		return `${booking.location} → ${booking.endLocation}`
	}
	return booking.location ?? booking.endLocation
}

function fileHref(fileId: number): string {
	return generateUrl(`/f/${fileId}`)
}

async function load(tripId: string): Promise<void> {
	loaded.value = false
	bookings.value = []
	try {
		const fetched = await listBookings(tripId)
		if (tripId === props.tripId) {
			bookings.value = fetched
			loaded.value = true
		}
	} catch (error) {
		reportError(t('tripbook', 'Could not load bookings'), error)
	}
}

watch(() => props.tripId, (id) => {
	expanded.value = false
	dialogOpen.value = false
	editing.value = null
	void load(id)
}, { immediate: true })

function openCreate(): void {
	editing.value = null
	dialogOpen.value = true
}

function openEdit(booking: TripBooking): void {
	editing.value = booking
	dialogOpen.value = true
}

async function saveBooking(fields: TripBookingFields, pendingFiles: File[] = []): Promise<void> {
	if (saving.value) {
		return
	}
	saving.value = true
	try {
		let saved: TripBooking
		if (editing.value !== null) {
			saved = await updateBooking(props.tripId, editing.value.id, fields)
			bookings.value = bookings.value.map((b) => b.id === saved.id ? saved : b)
		} else {
			saved = await createBooking(props.tripId, fields)
			bookings.value = [...bookings.value, saved]
		}
		for (const file of pendingFiles) {
			try {
				saved = await uploadBookingAttachment(props.tripId, saved.id, file)
				bookings.value = bookings.value.map((b) => b.id === saved.id ? saved : b)
			} catch (error) {
				reportError(t('tripbook', 'Could not upload “{name}”', { name: file.name }), error)
			}
		}
		expanded.value = true
		dialogOpen.value = false
		editing.value = null
	} catch (error) {
		reportError(t('tripbook', 'Could not save the booking'), error)
	} finally {
		saving.value = false
	}
}

async function removeBooking(booking: TripBooking): Promise<void> {
	try {
		await deleteBooking(props.tripId, booking.id)
		bookings.value = bookings.value.filter((b) => b.id !== booking.id)
	} catch (error) {
		reportError(t('tripbook', 'Could not delete the booking'), error)
	}
}

async function copyCode(code: string): Promise<void> {
	if (await copyToClipboard(code)) {
		showSuccess(t('tripbook', 'Confirmation code copied'))
	}
}
</script>

<template>
	<section
		v-if="!props.printing || totalCount > 0"
		class="trip-bookings"
		:aria-label="t('tripbook', 'Bookings & documents')">
		<div class="trip-bookings__header">
			<button
				type="button"
				class="trip-bookings__toggle"
				:aria-expanded="expanded || Boolean(props.printing)"
				@click="expanded = !expanded">
				<CollapseIcon v-if="expanded || props.printing" :size="ICON_SIZE" aria-hidden="true" />
				<ExpandIcon v-else :size="ICON_SIZE" aria-hidden="true" />
				<TicketIcon :size="ICON_SIZE" aria-hidden="true" />
				<span class="trip-bookings__title">{{ t('tripbook', 'Bookings & documents') }}</span>
				<span v-if="totalCount > 0" class="trip-bookings__count">{{ totalCount }}</span>
			</button>
			<div v-if="!props.printing" class="trip-bookings__header-actions">
				<NcButton
					v-if="totalCount > 0"
					:href="tripIcsUrl(props.tripId)"
					download
					size="small"
					variant="tertiary"
					:title="t('tripbook', 'Export calendar (.ics)')">
					<template #icon>
						<CalendarExportIcon :size="18" />
					</template>
					{{ t('tripbook', 'Export .ics') }}
				</NcButton>
				<NcButton size="small" variant="tertiary" @click="openCreate">
					<template #icon>
						<PlusIcon :size="18" />
					</template>
					{{ t('tripbook', 'Add booking') }}
				</NcButton>
			</div>
		</div>

		<div v-if="expanded || props.printing" class="trip-bookings__body">
			<ul v-if="totalCount > 0" class="trip-bookings__list">
				<li v-for="booking in bookings" :key="booking.id" class="trip-bookings__card">
					<div class="trip-bookings__card-top">
						<div class="trip-bookings__card-heading">
							<span class="trip-bookings__kind">
								<component :is="KIND_ICONS[booking.kind]" :size="16" aria-hidden="true" />
								{{ kindLabel(booking.kind) }}
							</span>
							<strong class="trip-bookings__card-title">{{ booking.title }}</strong>
							<span v-if="booking.provider" class="trip-bookings__provider">· {{ booking.provider }}</span>
						</div>
						<div v-if="!props.printing" class="trip-bookings__card-actions">
							<button
								type="button"
								class="trip-bookings__icon-btn"
								:aria-label="t('tripbook', 'Edit {title}', { title: booking.title })"
								@click="openEdit(booking)">
								<EditIcon :size="18" aria-hidden="true" />
							</button>
							<button
								type="button"
								class="trip-bookings__icon-btn"
								:aria-label="t('tripbook', 'Delete {title}', { title: booking.title })"
								@click="removeBooking(booking)">
								<DeleteIcon :size="18" aria-hidden="true" />
							</button>
						</div>
					</div>

					<div class="trip-bookings__meta">
						<span v-if="scheduleSummary(booking)" class="trip-bookings__schedule">
							{{ scheduleSummary(booking) }}
						</span>
						<span v-if="locationSummary(booking)" class="trip-bookings__location">
							{{ locationSummary(booking) }}
						</span>
						<span v-if="booking.confirmationCode" class="trip-bookings__code">
							<code>{{ booking.confirmationCode }}</code>
							<button
								v-if="!props.printing"
								type="button"
								class="trip-bookings__copy"
								:title="t('tripbook', 'Copy confirmation code')"
								:aria-label="t('tripbook', 'Copy confirmation code')"
								@click="copyCode(booking.confirmationCode)">
								<CopyIcon :size="14" aria-hidden="true" />
							</button>
						</span>
						<a
							v-if="booking.url"
							class="trip-bookings__link"
							:href="booking.url"
							target="_blank"
							rel="noopener noreferrer">
							<OpenInNewIcon :size="14" aria-hidden="true" />
							{{ t('tripbook', 'Open booking') }}
						</a>
					</div>

					<p v-if="booking.notes" class="trip-bookings__notes">
						{{ booking.notes }}
					</p>

					<ul v-if="booking.attachments.length > 0" class="trip-bookings__files">
						<li v-for="att in booking.attachments" :key="att.fileId">
							<a
								v-if="!att.missing"
								class="trip-bookings__file-link"
								:href="fileHref(att.fileId)"
								target="_blank"
								rel="noopener">
								<FileIcon :size="15" aria-hidden="true" />
								<span>{{ att.name }}</span>
							</a>
							<span v-else class="trip-bookings__file-missing">
								<FileIcon :size="15" aria-hidden="true" />
								<span>{{ t('tripbook', 'File no longer in Files') }}</span>
							</span>
						</li>
					</ul>
				</li>
			</ul>
			<p v-else-if="loaded && !props.printing" class="trip-bookings__empty">
				{{ t('tripbook', 'No bookings yet. Add hotels, flights, trains or attach PDFs from Nextcloud Files.') }}
			</p>
		</div>

		<BookingDialog
			v-if="dialogOpen"
			v-model:open="dialogOpen"
			:booking="editing"
			:defaultStartDate="props.defaultStartDate"
			:saving="saving"
			@save="saveBooking" />
	</section>
</template>

<style scoped lang="scss">
.trip-bookings {
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large);
	background: var(--color-main-background);

	&__header {
		display: flex;
		flex-wrap: wrap;
		align-items: center;
		gap: calc(var(--default-grid-baseline) * 2);
		padding: calc(var(--default-grid-baseline) * 2) calc(var(--default-grid-baseline) * 3);
	}

	&__toggle {
		display: inline-flex;
		align-items: center;
		gap: calc(var(--default-grid-baseline) * 1.5);
		padding: 0;
		border: none;
		background: none;
		color: var(--color-main-text);
		font: inherit;
		font-weight: 600;
		cursor: pointer;

		&:focus-visible {
			outline: 2px solid var(--color-main-text);
			outline-offset: 2px;
			border-radius: var(--border-radius);
		}
	}

	&__count {
		padding: 2px 8px;
		border-radius: var(--border-radius-pill);
		background: var(--color-background-dark);
		color: var(--color-text-maxcontrast);
		font-size: var(--font-size-small);
		font-variant-numeric: tabular-nums;
	}

	&__header-actions {
		display: flex;
		align-items: center;
		gap: var(--default-grid-baseline);
		margin-inline-start: auto;
	}

	&__body {
		padding: 0 calc(var(--default-grid-baseline) * 3) calc(var(--default-grid-baseline) * 3);
	}

	&__list {
		display: flex;
		flex-direction: column;
		gap: calc(var(--default-grid-baseline) * 2);
		margin: 0;
		padding: 0;
		list-style: none;
	}

	&__card {
		display: flex;
		flex-direction: column;
		gap: calc(var(--default-grid-baseline) * 1.5);
		padding: calc(var(--default-grid-baseline) * 2.5);
		border: 1px solid var(--color-border);
		border-radius: var(--border-radius-large);
		background: var(--color-background-hover);
	}

	&__card-top {
		display: flex;
		align-items: flex-start;
		justify-content: space-between;
		gap: calc(var(--default-grid-baseline) * 2);
	}

	&__card-heading {
		display: flex;
		flex-wrap: wrap;
		align-items: center;
		gap: calc(var(--default-grid-baseline) * 1.5);
		min-width: 0;
	}

	&__kind {
		display: inline-flex;
		align-items: center;
		gap: 4px;
		padding: 2px 8px;
		border-radius: var(--border-radius-pill);
		background: var(--color-primary-element-light);
		color: var(--color-primary-element-light-text);
		font-size: var(--font-size-small);
		font-weight: 600;
	}

	&__card-title {
		overflow-wrap: anywhere;
	}

	&__provider {
		color: var(--color-text-maxcontrast);
		font-size: var(--font-size-small);
	}

	&__card-actions {
		display: flex;
		align-items: center;
		gap: 4px;
		flex-shrink: 0;
	}

	&__icon-btn {
		display: inline-flex;
		align-items: center;
		justify-content: center;
		width: 32px;
		height: 32px;
		padding: 0;
		border: none;
		border-radius: var(--border-radius-pill);
		background: transparent;
		color: var(--color-text-maxcontrast);
		cursor: pointer;

		&:hover {
			background: var(--color-background-dark);
			color: var(--color-main-text);
		}
	}

	&__meta {
		display: flex;
		flex-wrap: wrap;
		align-items: center;
		gap: calc(var(--default-grid-baseline) * 2);
		color: var(--color-text-maxcontrast);
		font-size: var(--font-size-small);
	}

	&__schedule {
		font-weight: 600;
		color: var(--color-main-text);
		font-variant-numeric: tabular-nums;
	}

	&__code {
		display: inline-flex;
		align-items: center;
		gap: 4px;
		padding: 2px 8px;
		border-radius: var(--border-radius);
		background: var(--color-main-background);
		border: 1px solid var(--color-border-dark);
		color: var(--color-main-text);

		code {
			font-family: monospace;
			font-weight: 600;
		}
	}

	&__copy {
		display: inline-flex;
		align-items: center;
		justify-content: center;
		padding: 2px;
		border: none;
		background: transparent;
		color: var(--color-text-maxcontrast);
		cursor: pointer;

		&:hover {
			color: var(--color-main-text);
		}
	}

	&__link {
		display: inline-flex;
		align-items: center;
		gap: 4px;
		color: var(--color-primary-element-text-dark);
		text-decoration: underline;
	}

	&__notes {
		margin: 0;
		white-space: pre-wrap;
		font-size: var(--font-size-small);
		overflow-wrap: anywhere;
	}

	&__files {
		display: flex;
		flex-wrap: wrap;
		gap: var(--default-grid-baseline);
		margin: 0;
		padding: 0;
		list-style: none;
	}

	&__file-link,
	&__file-missing {
		display: inline-flex;
		align-items: center;
		gap: 6px;
		padding: 4px 10px;
		border: 1px solid var(--color-border-dark);
		border-radius: var(--border-radius-pill);
		background: var(--color-main-background);
		font-size: var(--font-size-small);
		text-decoration: none;
	}

	&__file-link {
		color: var(--color-main-text);

		&:hover {
			background: var(--color-background-dark);
		}
	}

	&__file-missing {
		color: var(--color-text-maxcontrast);
		border-style: dashed;
	}

	&__empty {
		margin: 0;
		color: var(--color-text-maxcontrast);
		font-size: var(--font-size-small);
	}
}
</style>
