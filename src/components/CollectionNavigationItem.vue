<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { Collection } from '../api/types.ts'

import { t } from '@nextcloud/l10n'
import { computed, ref } from 'vue'
import NcActionButton from '@nextcloud/vue/components/NcActionButton'
import NcAppNavigationItem from '@nextcloud/vue/components/NcAppNavigationItem'
import NcCounterBubble from '@nextcloud/vue/components/NcCounterBubble'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import FolderIcon from 'vue-material-design-icons/FolderOutline.vue'
import DeleteIcon from 'vue-material-design-icons/TrashCanOutline.vue'
import { useCollectionEditing } from '../composables/useCollectionEditing.ts'
import { ICON_SIZE } from '../models/ui.ts'
import { RouteName } from '../routeNames.ts'

const props = defineProps<{
	collection: Collection
	count?: number
}>()

const { rename, remove } = useCollectionEditing()
const confirmingDelete = ref(false)

const deleteButtons = computed(() => [
	{ label: t('tripbook', 'Cancel') },
	{ label: t('tripbook', 'Delete collection'), variant: 'error' as const, callback: () => remove(props.collection) },
])
</script>

<template>
	<NcAppNavigationItem
		:name="props.collection.name"
		:to="{ name: RouteName.Collection, params: { collectionId: props.collection.id } }"
		editable
		:editLabel="t('tripbook', 'Rename')"
		@update:name="rename(props.collection, $event)">
		<template #icon>
			<FolderIcon :size="ICON_SIZE" />
		</template>
		<template v-if="props.count" #counter>
			<NcCounterBubble :count="props.count" />
		</template>
		<template #actions>
			<NcActionButton closeAfterClick @click="confirmingDelete = true">
				<template #icon>
					<DeleteIcon :size="ICON_SIZE" />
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
