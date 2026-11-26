<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { Collection } from '../api/types.ts'

import { t } from '@nextcloud/l10n'
import { computed, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import NcActionButton from '@nextcloud/vue/components/NcActionButton'
import NcAppNavigationItem from '@nextcloud/vue/components/NcAppNavigationItem'
import NcCounterBubble from '@nextcloud/vue/components/NcCounterBubble'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import FolderIcon from 'vue-material-design-icons/FolderOutline.vue'
import DeleteIcon from 'vue-material-design-icons/TrashCanOutline.vue'
import { reportError } from '../notifications.ts'
import { RouteName } from '../routeNames.ts'
import { useCollectionsStore } from '../stores/collections.ts'

const props = defineProps<{
	collection: Collection
	count?: number
}>()

const collections = useCollectionsStore()
const route = useRoute()
const router = useRouter()
const confirmingDelete = ref(false)

const deleteButtons = computed(() => [
	{ label: t('tripbook', 'Cancel') },
	{ label: t('tripbook', 'Delete collection'), variant: 'error' as const, callback: remove },
])

async function rename(name: string): Promise<void> {
	const trimmed = name.trim()
	if (trimmed === '' || trimmed === props.collection.name) {
		return
	}
	try {
		await collections.update(props.collection.id, { name: trimmed })
	} catch (error) {
		reportError(t('tripbook', 'Could not rename the collection'), error)
	}
}

async function remove(): Promise<void> {
	const viewingIt = route.name === RouteName.Collection && route.params.id === props.collection.id
	try {
		await collections.remove(props.collection.id)
	} catch (error) {
		reportError(t('tripbook', 'Could not delete the collection'), error)
		return
	}
	if (viewingIt) {
		await router.push({ name: RouteName.Places })
	}
}
</script>

<template>
	<NcAppNavigationItem
		:name="props.collection.name"
		:to="{ name: RouteName.Collection, params: { id: props.collection.id } }"
		editable
		:editLabel="t('tripbook', 'Rename')"
		@update:name="rename">
		<template #icon>
			<FolderIcon :size="20" />
		</template>
		<template v-if="props.count" #counter>
			<NcCounterBubble :count="props.count" />
		</template>
		<template #actions>
			<NcActionButton closeAfterClick @click="confirmingDelete = true">
				<template #icon>
					<DeleteIcon :size="20" />
				</template>
				{{ t('tripbook', 'Delete') }}
			</NcActionButton>
		</template>
	</NcAppNavigationItem>
	<NcDialog
		v-model:open="confirmingDelete"
		:name="t('tripbook', 'Delete collection “{name}”?', { name: props.collection.name })"
		:message="t('tripbook', 'Its places stay in your library.')"
		:buttons="deleteButtons" />
</template>
