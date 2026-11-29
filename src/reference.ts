/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { App } from 'vue'
import type { PlaceReference } from './reference/placeReference.ts'

import { registerWidget } from '@nextcloud/vue/functions/registerReference'
import { createApp } from 'vue'
import PlaceReferenceCard from './reference/PlaceReferenceCard.vue'
import { PLACE_REFERENCE_TYPE } from './reference/placeReference.ts'

const mounted = new WeakMap<HTMLElement, App>()

// Draws a link to a place as a card where Nextcloud renders links (Text, Talk, Collectives, ...).
registerWidget(
	PLACE_REFERENCE_TYPE,
	(el, { richObject }) => {
		const app = createApp(PlaceReferenceCard, { place: richObject as unknown as PlaceReference })
		app.mount(el)
		mounted.set(el, app)
	},
	(el) => {
		mounted.get(el)?.unmount()
		mounted.delete(el)
	},
	{ hasInteractiveView: false },
)
