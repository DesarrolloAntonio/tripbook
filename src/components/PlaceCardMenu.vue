<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import { t } from '@nextcloud/l10n'
import { toRef } from 'vue'
import NcActionCaption from '@nextcloud/vue/components/NcActionCaption'
import NcActionCheckbox from '@nextcloud/vue/components/NcActionCheckbox'
import NcActions from '@nextcloud/vue/components/NcActions'
import NcActionText from '@nextcloud/vue/components/NcActionText'
import { usePlaceMemberships } from '../composables/usePlaceMemberships.ts'
import { useCollectionsStore } from '../stores/collections.ts'

const props = defineProps<{
	placeId: string
}>()

const collections = useCollectionsStore()
// The memberships are only asked for when the menu is opened.
const { load, isJoined, setJoined } = usePlaceMemberships(toRef(props, 'placeId'), { lazy: true })
</script>

<template>
	<NcActions :ariaLabel="t('tripbook', 'Add to collection')" @open="load">
		<NcActionCaption :name="t('tripbook', 'Add to collection')" />
		<NcActionText v-if="collections.sorted.length === 0">
			{{ t('tripbook', 'No collections yet') }}
		</NcActionText>
		<NcActionCheckbox
			v-for="collection in collections.sorted"
			:key="collection.id"
			:modelValue="isJoined(collection.id)"
			@update:modelValue="setJoined(collection.id, $event)">
			{{ collection.name }}
		</NcActionCheckbox>
	</NcActions>
</template>
