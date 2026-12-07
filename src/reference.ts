/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { App } from 'vue'
import type { PlaceReference } from './reference/placeReference.ts'
import type { TripReference } from './reference/tripReference.ts'

import { registerWidget } from '@nextcloud/vue/functions/registerReference'
import { createApp } from 'vue'
import PlaceReferenceCard from './reference/PlaceReferenceCard.vue'
import TripReferenceCard from './reference/TripReferenceCard.vue'
import { PLACE_REFERENCE_TYPE } from './reference/placeReference.ts'
import { TRIP_REFERENCE_TYPE } from './reference/tripReference.ts'

const mounted = new WeakMap<HTMLElement, App>()

function unmount(el: HTMLElement): void {
	mounted.get(el)?.unmount()
	mounted.delete(el)
}

// Draws a link to a place as a card where Nextcloud renders links (Text, Talk, Collectives, ...).
registerWidget(
	PLACE_REFERENCE_TYPE,
	(el, { richObject }) => {
		const app = createApp(PlaceReferenceCard, { place: richObject as unknown as PlaceReference })
		app.mount(el)
		mounted.set(el, app)
	},
	unmount,
	{ hasInteractiveView: false },
)

// Draws a link to a trip as a card where Nextcloud renders links (Text, Talk, Collectives, ...).
registerWidget(
	TRIP_REFERENCE_TYPE,
	(el, { richObject }) => {
		const app = createApp(TripReferenceCard, { trip: richObject as unknown as TripReference })
		app.mount(el)
		mounted.set(el, app)
	},
	unmount,
	{ hasInteractiveView: false },
)
