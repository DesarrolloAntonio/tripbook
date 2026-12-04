<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import { t } from '@nextcloud/l10n'
import NcDialog from '@nextcloud/vue/components/NcDialog'

defineProps<{
	open: boolean
}>()

const emit = defineEmits<{
	keep: []
	discard: []
}>()

const buttons = [
	{ label: t('tripbook', 'Keep editing'), variant: 'tertiary' as const, callback: () => emit('keep') },
	{ label: t('tripbook', 'Discard'), variant: 'error' as const, callback: () => emit('discard') },
]
</script>

<template>
	<NcDialog
		:open="open"
		:name="t('tripbook', 'Discard the changes?')"
		:message="t('tripbook', 'What you changed in this form has not been saved.')"
		:buttons="buttons"
		noClose />
</template>
