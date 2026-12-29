<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { BookingAttachment, BookingKind, TripBooking, TripBookingFields } from '../api/types.ts'

import { showError } from '@nextcloud/dialogs'
import { computed, ref, watch } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcTextArea from '@nextcloud/vue/components/NcTextArea'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import CloseIcon from 'vue-material-design-icons/Close.vue'
import FileIcon from 'vue-material-design-icons/FileDocumentOutline.vue'
import AttachIcon from 'vue-material-design-icons/Paperclip.vue'
import UploadIcon from 'vue-material-design-icons/UploadOutline.vue'
import { useEscapeToClose } from '../composables/useEscapeToClose.ts'
import { n, t } from '../l10n.ts'
import { reportError } from '../reportError.ts'
import { pickFiles } from '../utils/pickFiles.ts'

const open = defineModel<boolean>('open', { required: true })

const props = defineProps<{
	booking?: TripBooking | null
	defaultStartDate?: string | null
	saving?: boolean
}>()

const emit = defineEmits<{
	save: [fields: TripBookingFields, pendingFiles: File[]]
}>()

useEscapeToClose(open)

interface AttachedChip {
	fileId: number
	name: string
	missing: boolean
}

const MAX_UPLOAD_BYTES = 25 * 1024 * 1024

const kind = ref<BookingKind>('lodging')
const title = ref('')
const startDate = ref('')
const startTime = ref('')
const endDate = ref('')
const endTime = ref('')
const location = ref('')
const endLocation = ref('')
const provider = ref('')
const confirmationCode = ref('')
const url = ref('')
const notes = ref('')
const attachments = ref<AttachedChip[]>([])
const pendingFiles = ref<File[]>([])
const fileInput = ref<HTMLInputElement | null>(null)

const isEditing = computed(() => props.booking !== null && props.booking !== undefined)
const isLodging = computed(() => kind.value === 'lodging')
const isTransport = computed(() => ['flight', 'train', 'car', 'bus', 'ferry'].includes(kind.value))
const allowsDateLine = computed(() => kind.value === 'flight' || kind.value === 'ferry')
const showEndLocation = computed(() => isTransport.value || endLocation.value.trim() !== '')

const startLabel = computed(() => {
	if (isLodging.value) {
		return t('tripbook', 'Check-in')
	}
	if (isTransport.value) {
		return t('tripbook', 'Departure')
	}
	return t('tripbook', 'Start')
})

const endLabel = computed(() => {
	if (isLodging.value) {
		return t('tripbook', 'Check-out')
	}
	if (isTransport.value) {
		return t('tripbook', 'Arrival')
	}
	return t('tripbook', 'End')
})

const kindOptions = computed<{ value: BookingKind, label: string }[]>(() => [
	{ value: 'lodging', label: t('tripbook', 'Lodging') },
	{ value: 'flight', label: t('tripbook', 'Flight') },
	{ value: 'train', label: t('tripbook', 'Train') },
	{ value: 'car', label: t('tripbook', 'Car rental') },
	{ value: 'bus', label: t('tripbook', 'Bus') },
	{ value: 'ferry', label: t('tripbook', 'Ferry') },
	{ value: 'activity', label: t('tripbook', 'Activity / ticket') },
	{ value: 'other', label: t('tripbook', 'Other') },
])

function previousIsoDay(iso: string): string {
	const [y = 0, m = 1, d = 1] = iso.split('-').map(Number)
	const dt = new Date(Date.UTC(y, m - 1, d))
	dt.setUTCDate(dt.getUTCDate() - 1)
	return dt.toISOString().slice(0, 10)
}

const invalidDates = computed(() => {
	if (startDate.value === '' || endDate.value === '') {
		return false
	}
	const minEnd = allowsDateLine.value ? previousIsoDay(startDate.value) : startDate.value
	return endDate.value < minEnd
})
const valid = computed(() => title.value.trim() !== '' && !invalidDates.value)

const buttons = computed(() => [
	{ label: t('tripbook', 'Cancel'), disabled: Boolean(props.saving) },
	{
		label: props.saving ? t('tripbook', 'Saving…') : (isEditing.value ? t('tripbook', 'Save') : t('tripbook', 'Add booking')),
		type: 'submit' as const,
		variant: 'primary' as const,
		disabled: !valid.value || Boolean(props.saving),
	},
])

function populate(booking: TripBooking | null | undefined): void {
	if (booking) {
		kind.value = booking.kind
		title.value = booking.title
		startDate.value = booking.startDate ?? ''
		startTime.value = booking.startTime ?? ''
		endDate.value = booking.endDate ?? ''
		endTime.value = booking.endTime ?? ''
		location.value = booking.location ?? ''
		endLocation.value = booking.endLocation ?? ''
		provider.value = booking.provider ?? ''
		confirmationCode.value = booking.confirmationCode ?? ''
		url.value = booking.url ?? ''
		notes.value = booking.notes ?? ''
		attachments.value = booking.attachments.map((att: BookingAttachment) => ({
			fileId: att.fileId,
			name: att.name,
			missing: att.missing,
		}))
		pendingFiles.value = []
	} else {
		kind.value = 'lodging'
		title.value = ''
		startDate.value = props.defaultStartDate ?? ''
		startTime.value = ''
		endDate.value = ''
		endTime.value = ''
		location.value = ''
		endLocation.value = ''
		provider.value = ''
		confirmationCode.value = ''
		url.value = ''
		notes.value = ''
		attachments.value = []
		pendingFiles.value = []
	}
}

watch(open, (isOpen) => {
	if (isOpen) {
		populate(props.booking)
	}
}, { immediate: true })

async function attachFromFiles(): Promise<void> {
	try {
		const picked = await pickFiles(t('tripbook', 'Attach files from Files'))
		if (picked.length === 0) {
			return
		}
		const existingIds = new Set(attachments.value.map((att) => att.fileId))
		for (const file of picked) {
			if (!existingIds.has(file.id)) {
				existingIds.add(file.id)
				attachments.value = [...attachments.value, { fileId: file.id, name: file.name, missing: false }]
			}
		}
	} catch (error) {
		reportError(t('tripbook', 'Could not pick files'), error)
	}
}

function removeAttachment(fileId: number): void {
	attachments.value = attachments.value.filter((att) => att.fileId !== fileId)
}

function chooseUploadFiles(): void {
	fileInput.value?.click()
}

function onUploadFilesSelected(event: Event): void {
	const input = event.target as HTMLInputElement
	const picked = input.files ? [...input.files] : []
	input.value = ''
	let tooLarge = 0
	const accepted: File[] = []
	for (const file of picked) {
		if (file.size > MAX_UPLOAD_BYTES) {
			tooLarge++
		} else {
			accepted.push(file)
		}
	}
	if (tooLarge > 0) {
		showError(n('tripbook', '%n file skipped (larger than 25 MB)', '%n files skipped (larger than 25 MB)', tooLarge))
	}
	if (accepted.length > 0) {
		pendingFiles.value = [...pendingFiles.value, ...accepted]
	}
}

function removePendingFile(index: number): void {
	pendingFiles.value = pendingFiles.value.filter((_, i) => i !== index)
}

function submit(): void {
	if (!valid.value || props.saving) {
		return
	}
	emit('save', {
		kind: kind.value,
		title: title.value.trim(),
		startDate: startDate.value || null,
		startTime: startTime.value || null,
		endDate: endDate.value || null,
		endTime: endTime.value || null,
		location: location.value.trim() || null,
		endLocation: endLocation.value.trim() || null,
		provider: provider.value.trim() || null,
		confirmationCode: confirmationCode.value.trim() || null,
		url: url.value.trim() || null,
		notes: notes.value.trim() || null,
		fileIds: attachments.value.map((att) => att.fileId),
	}, [...pendingFiles.value])
}
</script>

<template>
	<NcDialog
		v-model:open="open"
		:name="isEditing ? t('tripbook', 'Edit booking') : t('tripbook', 'Add booking')"
		:buttons="buttons"
		isForm
		contentClasses="booking-dialog"
		@submit="submit">
		<div class="booking-form">
			<div class="booking-form__row">
				<label class="booking-form__field booking-form__field--kind">
					<span class="booking-form__label">{{ t('tripbook', 'Type') }}</span>
					<select v-model="kind" class="booking-form__select">
						<option v-for="opt in kindOptions" :key="opt.value" :value="opt.value">
							{{ opt.label }}
						</option>
					</select>
				</label>
				<NcTextField
					v-model="title"
					class="booking-form__field booking-form__field--title"
					:label="t('tripbook', 'Title')"
					:placeholder="isLodging ? t('tripbook', 'For example: Hotel Rossio') : t('tripbook', 'For example: IB3162 Madrid → Lisbon')"
					labelOutside
					required />
			</div>

			<div class="booking-form__row">
				<label class="booking-form__field">
					<span class="booking-form__label">{{ startLabel }}</span>
					<div class="booking-form__datetime">
						<input
							v-model="startDate"
							type="date"
							class="booking-form__input"
							:aria-label="`${startLabel} (${t('tripbook', 'Date')})`">
						<input
							v-model="startTime"
							type="time"
							class="booking-form__input booking-form__input--time"
							:aria-label="`${startLabel} (${t('tripbook', 'Time')})`">
					</div>
				</label>
				<label class="booking-form__field">
					<span class="booking-form__label">{{ endLabel }}</span>
					<div class="booking-form__datetime">
						<input
							v-model="endDate"
							type="date"
							class="booking-form__input"
							:aria-label="`${endLabel} (${t('tripbook', 'Date')})`">
						<input
							v-model="endTime"
							type="time"
							class="booking-form__input booking-form__input--time"
							:aria-label="`${endLabel} (${t('tripbook', 'Time')})`">
					</div>
				</label>
			</div>
			<p v-if="invalidDates" class="booking-form__error" role="alert">
				{{ allowsDateLine ? t('tripbook', 'End date can be at most one day before start date.') : t('tripbook', 'End date must be on or after start date.') }}
			</p>

			<div class="booking-form__row">
				<NcTextField
					v-model="provider"
					class="booking-form__field"
					:label="t('tripbook', 'Provider')"
					:placeholder="t('tripbook', 'Airline, hotel chain or agency')"
					labelOutside />
				<NcTextField
					v-model="confirmationCode"
					class="booking-form__field"
					:label="t('tripbook', 'Confirmation code')"
					:placeholder="t('tripbook', 'Booking reference / PNR')"
					labelOutside />
			</div>

			<div v-if="showEndLocation" class="booking-form__row">
				<NcTextField
					v-model="location"
					class="booking-form__field"
					:label="t('tripbook', 'Departure location')"
					:placeholder="t('tripbook', 'For example: Madrid (MAD)')"
					labelOutside />
				<NcTextField
					v-model="endLocation"
					class="booking-form__field"
					:label="t('tripbook', 'Arrival location')"
					:placeholder="t('tripbook', 'For example: Munich (MUC)')"
					labelOutside />
			</div>

			<div class="booking-form__row">
				<NcTextField
					v-if="!showEndLocation"
					v-model="location"
					class="booking-form__field"
					:label="t('tripbook', 'Location')"
					:placeholder="t('tripbook', 'Address, terminal or station')"
					labelOutside />
				<NcTextField
					v-model="url"
					class="booking-form__field"
					type="url"
					:label="t('tripbook', 'Link')"
					placeholder="https://…"
					labelOutside />
			</div>

			<NcTextArea
				v-model="notes"
				:label="t('tripbook', 'Notes')"
				:placeholder="t('tripbook', 'Seat numbers, check-in instructions, cancellation policy…')"
				labelOutside />

			<div class="booking-form__attachments">
				<div class="booking-form__attachments-header">
					<span class="booking-form__label">{{ t('tripbook', 'Attached documents (Nextcloud Files)') }}</span>
					<div class="booking-form__attachments-actions">
						<NcButton size="small" type="button" @click="chooseUploadFiles">
							<template #icon>
								<UploadIcon :size="18" />
							</template>
							{{ t('tripbook', 'Upload file') }}
						</NcButton>
						<NcButton size="small" type="button" @click="attachFromFiles">
							<template #icon>
								<AttachIcon :size="18" />
							</template>
							{{ t('tripbook', 'Attach from Files') }}
						</NcButton>
					</div>
					<input
						ref="fileInput"
						type="file"
						multiple
						class="booking-form__file-input"
						tabindex="-1"
						aria-hidden="true"
						@change="onUploadFilesSelected">
				</div>
				<ul v-if="attachments.length > 0 || pendingFiles.length > 0" class="booking-form__file-list">
					<li v-for="att in attachments" :key="att.fileId" class="booking-form__file-chip">
						<FileIcon :size="16" aria-hidden="true" />
						<span class="booking-form__file-name">
							{{ att.missing ? t('tripbook', 'Missing file (#{id})', { id: att.fileId }) : att.name }}
						</span>
						<button
							type="button"
							class="booking-form__file-remove"
							:aria-label="t('tripbook', 'Remove attachment')"
							@click="removeAttachment(att.fileId)">
							<CloseIcon :size="14" aria-hidden="true" />
						</button>
					</li>
					<li v-for="(file, index) in pendingFiles" :key="`pending-${index}-${file.name}`" class="booking-form__file-chip">
						<UploadIcon :size="16" aria-hidden="true" />
						<span class="booking-form__file-name">{{ file.name }}</span>
						<button
							type="button"
							class="booking-form__file-remove"
							:aria-label="t('tripbook', 'Remove attachment')"
							@click="removePendingFile(index)">
							<CloseIcon :size="14" aria-hidden="true" />
						</button>
					</li>
				</ul>
				<p v-else class="booking-form__hint">
					{{ t('tripbook', 'Upload PDFs or boarding passes, or link files already in your Files without duplicating them.') }}
				</p>
			</div>
		</div>
	</NcDialog>
</template>

<style scoped lang="scss">
.booking-form {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 3);

	&__row {
		display: flex;
		flex-wrap: wrap;
		gap: calc(var(--default-grid-baseline) * 2);
	}

	&__field {
		display: flex;
		flex: 1 1 200px;
		flex-direction: column;
		gap: var(--default-grid-baseline);

		&--kind {
			flex: 0 1 180px;
		}

		&--title {
			flex: 2 1 240px;
		}
	}

	&__label {
		font-size: var(--font-size-small);
		font-weight: 600;
		color: var(--color-main-text);
	}

	&__select,
	&__input {
		height: 44px;
		padding: 0 calc(var(--default-grid-baseline) * 2);
		border: 2px solid var(--color-border-dark);
		border-radius: var(--border-radius-large);
		background: var(--color-main-background);
		color: var(--color-main-text);
		font: inherit;
	}

	&__datetime {
		display: flex;
		gap: var(--default-grid-baseline);
	}

	&__input--time {
		width: 112px;
	}

	&__error {
		margin: 0;
		color: var(--color-error);
		font-size: var(--font-size-small);
	}

	&__attachments {
		display: flex;
		flex-direction: column;
		gap: calc(var(--default-grid-baseline) * 1.5);
	}

	&__attachments-header {
		display: flex;
		flex-wrap: wrap;
		align-items: center;
		justify-content: space-between;
		gap: calc(var(--default-grid-baseline) * 2);
	}

	&__attachments-actions {
		display: flex;
		flex-wrap: wrap;
		gap: var(--default-grid-baseline);
	}

	&__file-input {
		display: none;
	}

	&__file-list {
		display: flex;
		flex-wrap: wrap;
		gap: var(--default-grid-baseline);
		margin: 0;
		padding: 0;
		list-style: none;
	}

	&__file-chip {
		display: inline-flex;
		align-items: center;
		gap: 6px;
		padding: 4px 10px;
		border: 1px solid var(--color-border-dark);
		border-radius: var(--border-radius-pill);
		background: var(--color-background-hover);
		font-size: var(--font-size-small);
	}

	&__file-name {
		max-width: 240px;
		overflow: hidden;
		text-overflow: ellipsis;
		white-space: nowrap;
	}

	&__file-remove {
		display: inline-flex;
		align-items: center;
		justify-content: center;
		width: 20px;
		height: 20px;
		padding: 0;
		border: none;
		border-radius: 50%;
		background: transparent;
		color: var(--color-text-maxcontrast);
		cursor: pointer;

		&:hover {
			background: var(--color-background-dark);
			color: var(--color-main-text);
		}
	}

	&__hint {
		margin: 0;
		color: var(--color-text-maxcontrast);
		font-size: var(--font-size-small);
	}
}
</style>
