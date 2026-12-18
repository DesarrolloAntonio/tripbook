/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/** Minimal shape a photo needs to be shown in `PhotoLightbox` (satisfied by both `TripPhoto` and `Photo`). */
export interface LightboxPhoto {
	id: string
	fileId: number | null
	externalSource?: string | null
	externalId?: string | null
	takenAt?: string | null
	latitude?: number | null
	longitude?: number | null
	stopId?: string | null
	caption?: string | null
	attribution?: string | null
	sourceUrl?: string | null
}
