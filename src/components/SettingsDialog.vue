<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import { onMounted } from 'vue'
import NcAppSettingsDialog from '@nextcloud/vue/components/NcAppSettingsDialog'
import NcAppSettingsSection from '@nextcloud/vue/components/NcAppSettingsSection'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import LocationPicker from './LocationPicker.vue'
import SettingsAbout from './SettingsAbout.vue'
import SettingsImmich from './SettingsImmich.vue'
import SettingsTags from './SettingsTags.vue'
import { useSettingsForm } from '../composables/useSettingsForm.ts'
import { t } from '../l10n.ts'
import { useSettingsStore } from '../stores/settings.ts'
import { useUiStore } from '../stores/ui.ts'

const ui = useUiStore()
const { config } = useSettingsStore()
const form = useSettingsForm()
const { loading, saving, home, photoFolder, homeChanged, photoFolderChanged, photoFolderMessage, load, chooseHome, pickHome, clearHome, saveHome, savePhotoFolder } = form
const { matchRadius, matchRadiusChanged, matchRadiusMessage, saveMatchRadius } = form

onMounted(load)
</script>

<template>
	<NcAppSettingsDialog
		:open="ui.settingsOpen"
		:name="t('tripbook', 'Tripbook settings')"
		showNavigation
		noVersion
		@update:open="ui.closeSettings">
		<NcAppSettingsSection id="home" :name="t('tripbook', 'Home')">
			<NcLoadingIcon v-if="loading" :size="32" />
			<form v-else class="settings-section" @submit.prevent="saveHome">
				<p class="settings-section__hint">
					{{ t('tripbook', 'Drive times are counted from here.') }}
					{{ t('tripbook', 'Drive times update in the background after changing home.') }}
				</p>
				<LocationPicker
					:latitude="home?.lat ?? null"
					:longitude="home?.lon ?? null"
					@choose="chooseHome"
					@pick="pickHome"
					@clear="clearHome" />
				<NcButton type="submit" variant="primary" :disabled="saving || !homeChanged">
					{{ t('tripbook', 'Save home') }}
				</NcButton>
			</form>
		</NcAppSettingsSection>

		<NcAppSettingsSection id="photo-folder" :name="t('tripbook', 'Photo folder')">
			<NcLoadingIcon v-if="loading" :size="32" />
			<form v-else class="settings-section" @submit.prevent="savePhotoFolder">
				<p class="settings-section__hint">
					{{ t('tripbook', 'The folder in your Files where new photos are stored. Photos already stored stay where they are.') }}
				</p>
				<NcTextField
					v-model="photoFolder"
					:label="t('tripbook', 'Folder')"
					:error="photoFolderMessage !== null"
					:helperText="photoFolderMessage ?? ''" />
				<NcButton
					type="submit"
					variant="primary"
					:disabled="saving || !photoFolderChanged || photoFolderMessage !== null">
					{{ t('tripbook', 'Save folder') }}
				</NcButton>
			</form>
		</NcAppSettingsSection>

		<NcAppSettingsSection id="trips" :name="t('tripbook', 'Trips')">
			<NcLoadingIcon v-if="loading" :size="32" />
			<form v-else class="settings-section" @submit.prevent="saveMatchRadius">
				<p class="settings-section__hint">
					{{ t('tripbook', 'A stop of a trip asks whether you were at one of your places when the place is this near.') }}
				</p>
				<NcTextField
					v-model="matchRadius"
					type="number"
					:label="t('tripbook', 'Distance in metres')"
					:error="matchRadiusMessage !== null"
					:helperText="matchRadiusMessage ?? ''" />
				<NcButton
					type="submit"
					variant="primary"
					:disabled="saving || !matchRadiusChanged || matchRadiusMessage !== null">
					{{ t('tripbook', 'Save distance') }}
				</NcButton>
			</form>
		</NcAppSettingsSection>

		<NcAppSettingsSection v-if="config.immichConfigured" id="immich" name="Immich">
			<SettingsImmich />
		</NcAppSettingsSection>

		<NcAppSettingsSection id="tags" :name="t('tripbook', 'Tags')">
			<SettingsTags />
		</NcAppSettingsSection>

		<NcAppSettingsSection id="about" :name="t('tripbook', 'About')">
			<SettingsAbout
				:version="config.version"
				:repositoryUrl="config.repositoryUrl"
				:documentationUrl="config.documentationUrl"
				:donationUrl="config.donationUrl" />
		</NcAppSettingsSection>
	</NcAppSettingsDialog>
</template>

<style scoped lang="scss">
.settings-section {
	display: flex;
	flex-direction: column;
	align-items: flex-start;
	gap: calc(var(--default-grid-baseline) * 3);

	&__hint {
		margin: 0;
		color: var(--color-text-maxcontrast);
	}
}
</style>
