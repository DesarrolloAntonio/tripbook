/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { startStubService, useAppConfig } from './stubService.ts'

/** What the stub says a drive is long, whatever the points. */
export const STUB_ROUTE_METRES = 187_400

/** The stub calls a spot north of this latitude one name, and the rest the other. */
const SPLIT_LATITUDE = 64

export const NORTHERN_NAME = 'Old Harbour'

export const SOUTHERN_NAME = 'Black Beach'

/** The reverse geocoding of Nominatim: a named sight at every position. */
function nameAt(query: URLSearchParams): unknown {
	const name = Number(query.get('lat')) > SPLIT_LATITUDE ? NORTHERN_NAME : SOUTHERN_NAME
	return { name, category: 'tourism', address: {} }
}

/** The route of OSRM with its line: straight through the points asked for (longitude,latitude;…). */
function routeThrough(path: string): unknown {
	const coordinates = path.slice(path.lastIndexOf('/') + 1).split(';').map((point) => point.split(',').map(Number))
	return { code: 'Ok', routes: [{ distance: STUB_ROUTE_METRES, duration: 0, geometry: { type: 'LineString', coordinates } }] }
}

/**
 * Has the server ask a local stand-in for the names of the stops and for the route between
 * them, so that a test neither depends on the public services nor loads them. The returned
 * function restores the configured services.
 */
export async function useStubbedTripServices(): Promise<() => Promise<void>> {
	const stub = await startStubService((pathAndQuery) => {
		const url = new URL(pathAndQuery, 'http://stub')
		return url.pathname === '/reverse' ? nameAt(url.searchParams) : routeThrough(url.pathname)
	})
	const restoreGeocoding = await useAppConfig('nominatim_url', stub.url)
	const restoreRouting = await useAppConfig('osrm_url', stub.url)
	const restoreFootRouting = await useAppConfig('osrm_foot_url', stub.url)
	return async () => {
		await restoreFootRouting()
		await restoreRouting()
		await restoreGeocoding()
		await stub.stop()
	}
}
