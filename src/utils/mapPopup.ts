/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import '../styles/_map-popup.scss'

/** What the hover card of a place tells. */
export interface PopupPlace {
	name: string
	/** E.g. the drive time. */
	detail: string | null
	coverUrl: string | null
}

function element<K extends keyof HTMLElementTagNameMap>(tag: K, className: string, text?: string): HTMLElementTagNameMap[K] {
	const created = document.createElement(tag)
	created.className = className
	if (text !== undefined) {
		// Names come from users and from imports: always text, never markup.
		created.textContent = text
	}
	return created
}

/** The content of the hover card of a place: cover, name and detail. */
export function buildPopupContent({ name, detail, coverUrl }: PopupPlace): HTMLElement {
	const card = element('div', 'map-popup__card')
	if (coverUrl !== null) {
		const cover = element('img', 'map-popup__cover')
		cover.src = coverUrl
		cover.alt = ''
		card.append(cover)
	}
	card.append(element('strong', 'map-popup__name', name))
	if (detail !== null) {
		card.append(element('span', 'map-popup__detail', detail))
	}
	return card
}
