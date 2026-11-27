/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { APIRequestContext } from '@playwright/test'
import type { AddressInfo } from 'node:net'

import { expect } from '@playwright/test'
import { createServer } from 'node:http'
import { occ } from './nextcloud.ts'

const TRAVEL_JOB = 'OCA\\Tripbook\\BackgroundJob\\RecalculateTravel'

const SECONDS_PER_LATITUDE_DEGREE = 3600

const METERS_PER_SECOND = 20

const MAX_LISTED_JOBS = 10_000

/** The path of a route request: from longitude,latitude;to longitude,latitude. The captures are the latitudes. */
const ROUTE_PATH = /^\/route\/v1\/driving\/[^,]+,([^;]+);[^,]+,([^?]+)/

interface TravelJob {
	id: string
	argument: string
}

interface Home {
	lat: number
	lon: number
	label: string
}

/**
 * A routing service where one degree of latitude takes an hour to drive, so that a test
 * decides the drive time of a place by where it puts it.
 */
async function startRoutingStub(): Promise<{ url: string, stop: () => Promise<void> }> {
	const server = createServer((request, response) => {
		const match = ROUTE_PATH.exec(request.url ?? '')
		const duration = match === null ? 0 : Math.abs(Number(match[2]) - Number(match[1])) * SECONDS_PER_LATITUDE_DEGREE
		response.setHeader('Content-Type', 'application/json')
		response.end(JSON.stringify({ code: 'Ok', routes: [{ duration, distance: duration * METERS_PER_SECOND }] }))
	})
	await new Promise<void>((resolve) => server.listen(0, '127.0.0.1', resolve))
	const { port } = server.address() as AddressInfo
	return {
		url: `http://127.0.0.1:${port}`,
		stop: () => new Promise((resolve) => {
			server.close(() => resolve())
			server.closeAllConnections()
		}),
	}
}

async function configuredRoutingUrl(): Promise<string | undefined> {
	try {
		return (await occ('config:app:get', 'tripbook', 'osrm_url')).trim()
	} catch {
		// `config:app:get` fails for a key that was never set.
		return undefined
	}
}

/**
 * Lets the test decide drive times: the test user's home is `home` and the server routes
 * through the stub until the returned function is called, which restores both.
 */
export async function useStubbedRouting(api: APIRequestContext, home: Home): Promise<() => Promise<void>> {
	const stub = await startRoutingStub()
	const previousUrl = await configuredRoutingUrl()
	await occ('config:app:set', 'tripbook', 'osrm_url', '--value', stub.url)
	const previousHome = (await (await api.get('settings')).json()).ocs.data.home
	expect((await api.put('settings', { data: { home } })).ok()).toBe(true)

	return async () => {
		await api.put('settings', { data: { home: previousHome } })
		if (previousUrl === undefined) {
			await occ('config:app:delete', 'tripbook', 'osrm_url')
		} else {
			await occ('config:app:set', 'tripbook', 'osrm_url', '--value', previousUrl)
		}
		await stub.stop()
	}
}

/** Runs the queued drive time jobs of the given places, which the server leaves to the cron job. */
export async function computeDriveTimes(placeIds: string[]): Promise<void> {
	const jobs: TravelJob[] = JSON.parse(await occ('background-job:list', `--class=${TRAVEL_JOB}`, `--limit=${MAX_LISTED_JOBS}`, '--output=json'))
	const wanted = jobs.filter((job) => placeIds.includes(JSON.parse(job.argument).placeId))
	expect(wanted).toHaveLength(placeIds.length)
	for (const job of wanted) {
		await occ('background-job:execute', '--force-execute', job.id)
	}
}
