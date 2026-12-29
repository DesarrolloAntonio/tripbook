/*!
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { TripExpense, TripExpenseFields } from './types.ts'

import { ocsData, path } from './http.ts'

export function listExpenses(tripId: string): Promise<TripExpense[]> {
	return ocsData('GET', path`/trips/${tripId}/expenses`)
}

export function createExpense(tripId: string, fields: TripExpenseFields): Promise<TripExpense> {
	return ocsData('POST', path`/trips/${tripId}/expenses`, { body: fields })
}

export function updateExpense(tripId: string, expenseId: string, fields: TripExpenseFields): Promise<TripExpense> {
	return ocsData('PUT', path`/trips/${tripId}/expenses/${expenseId}`, { body: fields })
}

export function deleteExpense(tripId: string, expenseId: string): Promise<{ id: string, version: number }> {
	return ocsData('DELETE', path`/trips/${tripId}/expenses/${expenseId}`)
}

export function uploadExpenseAttachment(tripId: string, expenseId: string, file: File): Promise<TripExpense> {
	return ocsData('PUT', path`/trips/${tripId}/expenses/${expenseId}/attachments`, {
		params: { name: file.name || 'receipt' },
		body: file,
		contentType: file.type || 'application/octet-stream',
	})
}
