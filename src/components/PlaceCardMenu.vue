<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { PlaceSummary } from '../api/types.ts'

import { t } from '@nextcloud/l10n'
import { computed, ref } from 'vue'
import NcActionButton from '@nextcloud/vue/components/NcActionButton'
import NcActionCaption from '@nextcloud/vue/components/NcActionCaption'
import NcActionCheckbox from '@nextcloud/vue/components/NcActionCheckbox'
import NcActions from '@nextcloud/vue/components/NcActions'
import NcActionSeparator from '@nextcloud/vue/components/NcActionSeparator'
import NcActionText from '@nextcloud/vue/components/NcActionText'
import PlannedIcon from 'vue-material-design-icons/BookmarkOutline.vue'
import VisitedIcon from 'vue-material-design-icons/CheckCircleOutline.vue'
import DeleteIcon from 'vue-material-design-icons/DeleteOutline.vue'
import PencilIcon from 'vue-material-design-icons/PencilOutline.vue'
import DeletePlaceDialog from './DeletePlaceDialog.vue'
import { usePlaceDeletion } from '../composables/usePlaceDeletion.ts'
import { usePlaceMemberships } from '../composables/usePlaceMemberships.ts'
import { usePlaceNavigation } from '../composables/usePlaceNavigation.ts'
import { ICON_SIZE } from '../models/ui.ts'
import { reportSaveError } from '../reportError.ts'
import { useCollectionsStore } from '../stores/collections.ts'
import { usePlacesStore } from '../stores/places.ts'

const props = defineProps<{
	place: PlaceSummary
}>()

const collections = useCollectionsStore()
const places = usePlacesStore()
const { editPlace } = usePlaceNavigation()
const { deletePlace } = usePlaceDeletion()
// The memberships are only asked for when the menu is opened.
const { load, isJoined, setJoined } = usePlaceMemberships(computed(() => props.place.id), { lazy: true })

const visited = computed(() => props.place.status === 'visited')
const confirmingDelete = ref(false)

async function toggleVisited(): Promise<void> {
	const { id, version } = props.place
	try {
		await places.update(id, { status: visited.value ? 'planned' : 'visited' }, version)
	} catch (error) {
		reportSaveError(t('tripbook', 'Could not save the place'), error, id)
	}
}
</script>

<template>
	<!-- One root, so that the card's class and scoped style reach it; the dialog opens in the body. -->
	<div>
		<NcActions :ariaLabel="t('tripbook', 'Actions for {name}', { name: place.name })" @open="load">
			<NcActionButton :closeAfterClick="true" @click="toggleVisited">
				<template #icon>
					<PlannedIcon v-if="visited" :size="ICON_SIZE" />
					<VisitedIcon v-else :size="ICON_SIZE" />
				</template>
				{{ visited ? t('tripbook', 'Mark as planned') : t('tripbook', 'Mark as visited') }}
			</NcActionButton>
			<NcActionButton :closeAfterClick="true" @click="editPlace(place.id)">
				<template #icon>
					<PencilIcon :size="ICON_SIZE" />
				</template>
				{{ t('tripbook', 'Edit') }}
			</NcActionButton>
			<NcActionSeparator />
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
			<NcActionSeparator />
			<NcActionButton :closeAfterClick="true" @click="confirmingDelete = true">
				<template #icon>
					<DeleteIcon :size="ICON_SIZE" />
				</template>
				{{ t('tripbook', 'Delete') }}
			</NcActionButton>
		</NcActions>
		<DeletePlaceDialog
			v-model:open="confirmingDelete"
			:placeName="place.name"
			@confirm="deletePlace(place.id)" />
	</div>
</template>
