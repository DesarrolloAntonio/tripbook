<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import { t } from '@nextcloud/l10n'
import NcDialog from '@nextcloud/vue/components/NcDialog'

const open = defineModel<boolean>('open', { required: true })

defineProps<{
	placeName: string
}>()

const emit = defineEmits<{
	confirm: []
}>()

// A deleted place cannot be brought back (its id stays retired), hence no undo, only this question.
const buttons = [
	{ label: t('tripbook', 'Cancel'), variant: 'tertiary' as const },
	{ label: t('tripbook', 'Delete'), variant: 'error' as const, callback: () => emit('confirm') },
]
</script>

<template>
	<NcDialog
		v-model:open="open"
		:name="t('tripbook', 'Delete place')"
		:message="t('tripbook', 'Delete “{name}”? This cannot be undone.', { name: placeName })"
		:buttons="buttons" />
</template>
