<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import { t } from '@nextcloud/l10n'
import { watch } from 'vue'
import { useRoute } from 'vue-router'
import NcAppContent from '@nextcloud/vue/components/NcAppContent'
import { reportError } from '../reportError.ts'
import { useTripsStore } from '../stores/trips.ts'

const route = useRoute()
const trips = useTripsStore()

watch(() => route.params.tripId, async (tripId) => {
	if (typeof tripId !== 'string') {
		return
	}
	try {
		await trips.open(tripId)
	} catch (error) {
		reportError(t('tripbook', 'Could not load the trip'), error)
	}
}, { immediate: true })
</script>

<template>
	<NcAppContent :pageHeading="trips.current?.name ?? t('tripbook', 'Trip')">
		<h2 v-if="trips.current">
			{{ trips.current.name }}
		</h2>
	</NcAppContent>
</template>
