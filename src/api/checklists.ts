/*!
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type {
	ChecklistApplyResult,
	ChecklistItem,
	ChecklistItemChanges,
	ChecklistItemFields,
	ChecklistTemplate,
	ChecklistTemplateItem,
} from './types.ts'

import { ocsData, path } from './http.ts'

export function listChecklist(tripId: string): Promise<ChecklistItem[]> {
	return ocsData('GET', path`/trips/${tripId}/checklist`)
}

export function createChecklistItem(tripId: string, fields: ChecklistItemFields): Promise<ChecklistItem> {
	return ocsData('POST', path`/trips/${tripId}/checklist`, { body: fields })
}

export function updateChecklistItem(tripId: string, itemId: string, changes: ChecklistItemChanges): Promise<ChecklistItem> {
	return ocsData('PUT', path`/trips/${tripId}/checklist/${itemId}`, { body: changes })
}

export function deleteChecklistItem(tripId: string, itemId: string): Promise<{ id: string, version: number }> {
	return ocsData('DELETE', path`/trips/${tripId}/checklist/${itemId}`)
}

export function applyChecklistItems(tripId: string, items: ChecklistTemplateItem[]): Promise<ChecklistApplyResult> {
	return ocsData('POST', path`/trips/${tripId}/checklist/apply`, { body: { items } })
}

export function clearCheckedItems(tripId: string): Promise<{ removed: number }> {
	return ocsData('POST', path`/trips/${tripId}/checklist/clear-checked`)
}

export function listChecklistTemplates(): Promise<ChecklistTemplate[]> {
	return ocsData('GET', '/checklist-templates')
}

export function createChecklistTemplate(name: string, items: ChecklistTemplateItem[]): Promise<ChecklistTemplate> {
	return ocsData('POST', '/checklist-templates', { body: { name, items } })
}

export function updateChecklistTemplate(
	id: string,
	changes: { name?: string, items?: ChecklistTemplateItem[] },
): Promise<ChecklistTemplate> {
	return ocsData('PUT', path`/checklist-templates/${id}`, { body: changes })
}

export function deleteChecklistTemplate(id: string): Promise<{ id: string, version: number }> {
	return ocsData('DELETE', path`/checklist-templates/${id}`)
}
