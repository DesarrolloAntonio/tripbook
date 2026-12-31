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
		:buttons="buttons"
		:noClose="Boolean(props.importing)"
		:closeOnClickOutside="!props.importing"
		@update:open="onOpenChange" />
</template>
