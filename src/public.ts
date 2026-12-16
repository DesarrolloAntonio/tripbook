/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { PublicTripState } from './api/types.ts'

import { loadState } from '@nextcloud/initial-state'
import { createApp } from 'vue'
import PublicTripView from './views/PublicTripView.vue'

import './styles/print.scss'
import './styles/theme.scss'

const state = loadState<PublicTripState>('tripbook', 'publicTrip', { trip: null, mapStyleUrl: '' })

createApp(PublicTripView, {
	trip: state.trip,
	mapStyleUrl: state.mapStyleUrl,
}).mount('#tripbook-public')
