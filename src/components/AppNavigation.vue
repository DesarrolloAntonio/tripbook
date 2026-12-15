<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import NcAppNavigation from '@nextcloud/vue/components/NcAppNavigation'
import NcAppNavigationCaption from '@nextcloud/vue/components/NcAppNavigationCaption'
import NcAppNavigationItem from '@nextcloud/vue/components/NcAppNavigationItem'
import NcAppNavigationNew from '@nextcloud/vue/components/NcAppNavigationNew'
import NcAppNavigationNewItem from '@nextcloud/vue/components/NcAppNavigationNewItem'
import PlannedIcon from 'vue-material-design-icons/BookmarkOutline.vue'
import VisitedIcon from 'vue-material-design-icons/CheckCircleOutline.vue'
import CogIcon from 'vue-material-design-icons/Cog.vue'
import AllPlacesIcon from 'vue-material-design-icons/MapMarkerMultipleOutline.vue'
import MapIcon from 'vue-material-design-icons/MapOutline.vue'
import PlusIcon from 'vue-material-design-icons/Plus.vue'
import CategoryEditDialog from './CategoryEditDialog.vue'
import CategoryIcon from './CategoryIcon.vue'
import CategoryNavigationItem from './CategoryNavigationItem.vue'
import CollectionNavigationItem from './CollectionNavigationItem.vue'
import FilterNavigationItem from './FilterNavigationItem.vue'
import TripsNavigationSection from './TripsNavigationSection.vue'
import { BUILT_IN_CATEGORIES } from '../api/types.ts'
import { useCollectionEditing } from '../composables/useCollectionEditing.ts'
import { usePlaceNavigation } from '../composables/usePlaceNavigation.ts'
import { t } from '../l10n.ts'
import { categoryLook } from '../models/category.ts'
import { ICON_SIZE } from '../models/ui.ts'
import { reportError } from '../reportError.ts'
import { RouteName } from '../routeNames.ts'
import { useCategoriesStore } from '../stores/categories.ts'
import { useCollectionsStore } from '../stores/collections.ts'
import { usePlacesStore } from '../stores/places.ts'
import { useStatsStore } from '../stores/stats.ts'
import { useUiStore } from '../stores/ui.ts'

const route = useRoute()
const { createPlace } = usePlaceNavigation()
const { create: createCollection } = useCollectionEditing()
const creatingCategory = ref(false)
const statsStore = useStatsStore()
const collections = useCollectionsStore()
const categories = useCategoriesStore()
const places = usePlacesStore()
const ui = useUiStore()

const stats = computed(() => statsStore.stats)
const mapActive = computed(() => route.name === RouteName.Map || route.name === RouteName.MapPlace)

onMounted(async () => {
	try {
		await Promise.all([statsStore.load(), collections.load(), categories.load()])
	} catch (error) {
		reportError(t('tripbook', 'Could not load the navigation'), error)
	}
})
</script>

<template>
	<NcAppNavigation :aria-label="t('tripbook', 'Places')">
		<NcAppNavigationNew :text="t('tripbook', 'New place')" @click="createPlace">
			<template #icon>
				<PlusIcon :size="ICON_SIZE" />
			</template>
		</NcAppNavigationNew>

		<template #list>
			<FilterNavigationItem :name="t('tripbook', 'All places')" :filter="{}" :count="stats?.all">
				<template #icon>
					<AllPlacesIcon :size="ICON_SIZE" />
				</template>
			</FilterNavigationItem>
			<FilterNavigationItem :name="t('tripbook', 'Planned')" :filter="{ status: 'planned' }" :count="stats?.planned">
				<template #icon>
					<PlannedIcon :size="ICON_SIZE" />
				</template>
			</FilterNavigationItem>
			<FilterNavigationItem :name="t('tripbook', 'Visited')" :filter="{ status: 'visited' }" :count="stats?.visited">
				<template #icon>
					<VisitedIcon :size="ICON_SIZE" />
				</template>
			</FilterNavigationItem>
			<NcAppNavigationItem :name="t('tripbook', 'Map')" :active="mapActive" :to="{ name: RouteName.Map, query: places.routeQuery }">
				<template #icon>
					<MapIcon :size="ICON_SIZE" />
				</template>
			</NcAppNavigationItem>

			<NcAppNavigationCaption :name="t('tripbook', 'Collections')" />
			<CollectionNavigationItem
				v-for="collection in collections.sorted"
				:key="collection.id"
				:collection="collection"
				:count="stats?.collections[collection.id]" />
			<NcAppNavigationNewItem :name="t('tripbook', 'New collection')" @newItem="createCollection">
				<template #icon>
					<PlusIcon :size="ICON_SIZE" />
				</template>
			</NcAppNavigationNewItem>

			<TripsNavigationSection />

			<NcAppNavigationCaption :name="t('tripbook', 'Categories')" />
			<FilterNavigationItem
				v-for="category in BUILT_IN_CATEGORIES"
				:key="category"
				:name="categoryLook(category).plural"
				:filter="{ category }"
				:count="stats?.categories[category]">
				<template #icon>
					<CategoryIcon :look="categoryLook(category)" />
				</template>
			</FilterNavigationItem>
			<CategoryNavigationItem
				v-for="category in categories.sorted"
				:key="category.id"
				:category="category"
				:count="stats?.categories[category.id]" />
			<!-- A dialog rather than an inline name: a category also has an icon and a color to choose. -->
			<NcAppNavigationItem :name="t('tripbook', 'New category')" @click="creatingCategory = true">
				<template #icon>
					<PlusIcon :size="ICON_SIZE" />
				</template>
			</NcAppNavigationItem>
			<CategoryEditDialog v-if="creatingCategory" v-model:open="creatingCategory" />
		</template>

		<template #footer>
			<ul class="app-navigation-entry__settings">
				<NcAppNavigationItem :name="t('tripbook', 'Settings')" @click="ui.openSettings()">
					<template #icon>
						<CogIcon :size="ICON_SIZE" />
					</template>
				</NcAppNavigationItem>
			</ul>
		</template>
	</NcAppNavigation>
</template>
