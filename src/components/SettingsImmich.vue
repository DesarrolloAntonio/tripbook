<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { ImmichStatus } from '../api/types.ts'

import { showSuccess } from '@nextcloud/dialogs'
import { onMounted, ref } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import { deleteImmichCredentials, getImmichStatus, saveImmichCredentials } from '../api/immich.ts'
import { t } from '../l10n.ts'
import { reportError } from '../reportError.ts'

const loading = ref(true)
const saving = ref(false)
const status = ref<ImmichStatus | null>(null)
const apiKey = ref('')

async function load(): Promise<void> {
	loading.value = true
	try {
		status.value = await getImmichStatus()
	} catch (error) {
		reportError(t('tripbook', 'Could not check Immich connection'), error)
	} finally {
		loading.value = false
	}
}

async function connect(): Promise<void> {
	const trimmed = apiKey.value.trim()
	if (trimmed === '' || saving.value) {
		return
	}
	saving.value = true
	try {
		status.value = await saveImmichCredentials(trimmed)
		apiKey.value = ''
		showSuccess(t('tripbook', 'Connected to Immich'))
	} catch (error) {
		reportError(t('tripbook', 'Could not connect to Immich'), error)
	} finally {
		saving.value = false
	}
}

async function disconnect(): Promise<void> {
	if (saving.value) {
		return
	}
	saving.value = true
	try {
		status.value = await deleteImmichCredentials()
		showSuccess(t('tripbook', 'Disconnected from Immich'))
	} catch (error) {
		reportError(t('tripbook', 'Could not disconnect from Immich'), error)
	} finally {
		saving.value = false
	}
}

onMounted(load)
</script>

<template>
	<NcLoadingIcon v-if="loading" :size="32" />
	<div v-else class="settings-immich">
		<p class="settings-immich__hint">
			{{ t('tripbook', 'Connect your personal Immich API key to import trip albums or date ranges without copying photos into Nextcloud Files.') }}
		</p>
		<p class="settings-immich__hint">
			{{ t('tripbook', 'Recommended read-only permissions in Immich: album.read, asset.read and asset.view.') }}
		</p>

		<NcNoteCard v-if="status?.connected" type="success">
			{{ t('tripbook', 'Your Immich account is connected.') }}
		</NcNoteCard>

		<form class="settings-immich__form" @submit.prevent="connect">
			<NcTextField
				v-model="apiKey"
				type="password"
				:label="status?.connected ? t('tripbook', 'Replace Immich API key') : t('tripbook', 'Immich API key')"
				autocomplete="off" />
			<div class="settings-immich__actions">
				<NcButton type="submit" variant="primary" :disabled="saving || apiKey.trim() === ''">
					{{ status?.connected ? t('tripbook', 'Update API key') : t('tripbook', 'Connect Immich') }}
				</NcButton>
				<NcButton
					v-if="status?.connected"
					type="button"
					variant="tertiary"
					:disabled="saving"
					@click="disconnect">
					{{ t('tripbook', 'Disconnect') }}
				</NcButton>
			</div>
		</form>
	</div>
</template>

<style scoped lang="scss">
.settings-immich {
	display: flex;
	flex-direction: column;
	align-items: flex-start;
	gap: calc(var(--default-grid-baseline) * 3);

	&__hint {
		margin: 0;
		color: var(--color-text-maxcontrast);
	}

	&__form {
		display: flex;
		flex-direction: column;
		align-items: flex-start;
		gap: calc(var(--default-grid-baseline) * 3);
		width: 100%;
	}

	&__actions {
		display: flex;
		flex-wrap: wrap;
		gap: calc(var(--default-grid-baseline) * 2);
	}
}
</style>
