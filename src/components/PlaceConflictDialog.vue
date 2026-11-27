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
	reload: []
	overwrite: []
}>()

const buttons = [
	{ label: t('tripbook', 'Reload'), variant: 'secondary' as const, callback: () => emit('reload') },
	{ label: t('tripbook', 'Overwrite'), variant: 'error' as const, callback: () => emit('overwrite') },
]
</script>

<template>
	<NcDialog
		:open="open"
		:name="t('tripbook', 'This place changed elsewhere')"
		:message="t('tripbook', 'Someone saved this place since you opened it. Reload to see the latest version (your changes are lost), or overwrite it with your changes.')"
		:buttons="buttons"
		noClose />
</template>
