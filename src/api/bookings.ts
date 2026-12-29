/*!
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { TripBooking, TripBookingFields } from './types.ts'

import { ocsData, path } from './http.ts'

export function listBookings(tripId: string): Promise<TripBooking[]> {
	return ocsData('GET', path`/trips/${tripId}/bookings`)
}

export function createBooking(tripId: string, fields: TripBookingFields): Promise<TripBooking> {
	return ocsData('POST', path`/trips/${tripId}/bookings`, { body: fields })
}

export function updateBooking(tripId: string, bookingId: string, fields: TripBookingFields): Promise<TripBooking> {
	return ocsData('PUT', path`/trips/${tripId}/bookings/${bookingId}`, { body: fields })
}

export function deleteBooking(tripId: string, bookingId: string): Promise<{ id: string, version: number }> {
	return ocsData('DELETE', path`/trips/${tripId}/bookings/${bookingId}`)
}

export function uploadBookingAttachment(tripId: string, bookingId: string, file: File): Promise<TripBooking> {
	return ocsData('PUT', path`/trips/${tripId}/bookings/${bookingId}/attachments`, {
		params: { name: file.name || 'attachment' },
		body: file,
		contentType: file.type || 'application/octet-stream',
	})
}
