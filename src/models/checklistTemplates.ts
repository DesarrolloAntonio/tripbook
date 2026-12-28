/*!
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { ChecklistTemplateItem } from '../api/types.ts'

import { t } from '../l10n.ts'

export interface BuiltInChecklistTemplate {
	id: string
	name: string
	items: ChecklistTemplateItem[]
}

/** Suggested packing / preparation categories shown in the checklist form. */
export function checklistCategorySuggestions(): string[] {
	return [
		t('tripbook', 'Documents'),
		t('tripbook', 'Clothing'),
		t('tripbook', 'Toiletries'),
		t('tripbook', 'Tech'),
		t('tripbook', 'To-do'),
	]
}

/** Built-in starter templates available even before the user saves custom ones. */
export function builtInChecklistTemplates(): BuiltInChecklistTemplate[] {
	const docs = t('tripbook', 'Documents')
	const clothing = t('tripbook', 'Clothing')
	const toiletries = t('tripbook', 'Toiletries')
	const tech = t('tripbook', 'Tech')
	const todo = t('tripbook', 'To-do')

	return [
		{
			id: 'weekend',
			name: t('tripbook', 'Weekend getaway'),
			items: [
				{ category: docs, label: t('tripbook', 'ID card / driver’s license'), quantity: 1 },
				{ category: clothing, label: t('tripbook', 'T-shirts'), quantity: 3 },
				{ category: clothing, label: t('tripbook', 'Underwear and socks'), quantity: 3 },
				{ category: clothing, label: t('tripbook', 'Comfortable shoes'), quantity: 1 },
				{ category: clothing, label: t('tripbook', 'Light jacket'), quantity: 1 },
				{ category: toiletries, label: t('tripbook', 'Toothbrush and toothpaste'), quantity: 1 },
				{ category: tech, label: t('tripbook', 'Phone charger'), quantity: 1 },
				{ category: tech, label: t('tripbook', 'Power bank'), quantity: 1 },
			],
		},
		{
			id: 'flight',
			name: t('tripbook', 'Flight & hotel'),
			items: [
				{ category: docs, label: t('tripbook', 'Passport'), quantity: 1 },
				{ category: docs, label: t('tripbook', 'Boarding passes & hotel bookings'), quantity: 1 },
				{ category: docs, label: t('tripbook', 'Travel insurance'), quantity: 1 },
				{ category: docs, label: t('tripbook', 'Bank cards'), quantity: 1 },
				{ category: tech, label: t('tripbook', 'Travel power adapter'), quantity: 1 },
				{ category: tech, label: t('tripbook', 'Headphones'), quantity: 1 },
				{ category: toiletries, label: t('tripbook', 'Cabin-size liquids bag'), quantity: 1 },
				{ category: todo, label: t('tripbook', 'Online check-in'), quantity: 1 },
				{ category: todo, label: t('tripbook', 'Download offline maps'), quantity: 1 },
			],
		},
		{
			id: 'outdoors',
			name: t('tripbook', 'Outdoor & hiking'),
			items: [
				{ category: clothing, label: t('tripbook', 'Hiking boots'), quantity: 1 },
				{ category: clothing, label: t('tripbook', 'Rain jacket'), quantity: 1 },
				{ category: clothing, label: t('tripbook', 'Hat and sunglasses'), quantity: 1 },
				{ category: toiletries, label: t('tripbook', 'Sunscreen'), quantity: 1 },
				{ category: toiletries, label: t('tripbook', 'First-aid kit'), quantity: 1 },
				{ category: tech, label: t('tripbook', 'Headlamp'), quantity: 1 },
				{ category: todo, label: t('tripbook', 'Water bottle'), quantity: 1 },
				{ category: todo, label: t('tripbook', 'Download GPX tracks'), quantity: 1 },
			],
		},
	]
}
