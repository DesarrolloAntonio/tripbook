<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import { computed } from 'vue'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import { n, t } from '../l10n.ts'

const props = defineProps<{
	open: boolean
	duplicateCount: number
	totalCount: number
	importing?: boolean
}>()

const emit = defineEmits<{
	addNew: []
	addAll: []
	cancel: []
}>()

let handled = false

const hasNewStops = computed(() => props.totalCount > props.duplicateCount)

const message = computed(() => n(
	'tripbook',
	'%n of these stops is already in the trip',
	'%n of these stops are already in the trip',
	props.duplicateCount,
))

function choose(action: 'addNew' | 'addAll' | 'cancel'): void {
	handled = true
	if (action === 'addNew') {
		emit('addNew')
	} else if (action === 'addAll') {
		emit('addAll')
	} else {
		emit('cancel')
	}
}

function onOpenChange(open: boolean): void {
	if (!open && !handled && !props.importing) {
		emit('cancel')
	}
	handled = false
}

const buttons = computed(() => [
	{
		label: t('tripbook', 'Cancel'),
		variant: 'tertiary' as const,
		disabled: Boolean(props.importing),
		callback: () => choose('cancel'),
	},
	{
		label: t('tripbook', 'Add all'),
		variant: 'secondary' as const,
		disabled: Boolean(props.importing),
		callback: () => choose('addAll'),
	},
	{
		label: t('tripbook', 'Add only new ones'),
		variant: 'primary' as const,
		disabled: Boolean(props.importing) || !hasNewStops.value,
		callback: () => choose('addNew'),
	},
])
</script>

<template>
	<NcDialog
		:open="open"
		:name="t('tripbook', 'Import GPX')"
		:message="message"
		size="normal"
		class="gpx-duplicate-dialog-modal"
		dialogClasses="gpx-duplicate-dialog"
		:buttons="buttons"
		:noClose="Boolean(props.importing)"
		:closeOnClickOutside="!props.importing"
		@update:open="onOpenChange" />
</template>

<style lang="scss">
// NcDialog teleports to body, so layout rules for its modal/actions must be unscoped
// and scoped by the dialog's own classes.
.dialog.gpx-duplicate-dialog {
	.dialog__actions {
		flex-wrap: wrap;

		.button-vue {
			flex-shrink: 0;
		}
	}

	@media (max-width: 512px) {
		.dialog__actions {
			flex-direction: column-reverse;
			align-items: stretch;
			padding-inline: 2px 14px;

			.button-vue {
				width: 100%;
			}
		}
	}
}

@media (max-width: 512px) {
	.dialog__modal.gpx-duplicate-dialog-modal .modal-wrapper.modal-wrapper--normal .modal-container {
		width: calc(100% - 24px);
		max-width: 400px;
		height: auto;
		max-height: 90%;
		position: relative;
		top: unset;
		border-radius: var(--border-radius-container);
	}
}
</style>
