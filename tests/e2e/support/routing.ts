/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { APIRequestContext } from '@playwright/test'
import type { AddressInfo } from 'node:net'
import type { LatLon } from '../../../src/utils/geo.ts'

import { expect } from '@playwright/test'
import { createServer } from 'node:http'
import { occ } from './nextcloud.ts'

const TRAVEL_JOB = 'OCA\\Tripbook\\BackgroundJob\\RecalculateTravel'

const SECONDS_PER_LATITUDE_DEGREE = 3600

const METERS_PER_SECOND = 20

const MAX_LISTED_JOBS = 10_000

/** The path of a route request: from longitude,latitude;to longitude,latitude. */
const ROUTE_PATH = /^\/route\/v1\/driving\/([^,]+),([^;]+);([^,]+),([^?]+)/

interface TravelJob {
	id: string
	argument: string
}

interface Home {
	lat: number
	lon: number
	label: string
}

/** What the stub answers for a drive: seconds and meters. */
export interface StubRoute {
	duration: number
	distance: number
}

/** Decides the route of the stub from where to where. */
export type RoutePlanner = (from: LatLon, to: LatLon) => StubRoute

export interface RoutingStub {
	url: string
	stop: () => Promise<void>
}

/** One degree of latitude takes an hour: a test decides the drive time of a place by where it puts it. */
export function hourPerLatitudeDegree(from: LatLon, to: LatLon): StubRoute {
	const duration = Math.abs(to.lat - from.lat) * SECONDS_PER_LATITUDE_DEGREE
	return { duration, distance: duration * METERS_PER_SECOND }
}

/** A routing service (the OSRM route API) that answers every drive with `plan`. */
export async function startRoutingStub(plan: RoutePlanner): Promise<RoutingStub> {
	const server = createServer((request, response) => {
		const match = ROUTE_PATH.exec(request.url ?? '')
		const route = match === null
			? { duration: 0, distance: 0 }
			: plan({ lon: Number(match[1]), lat: Number(match[2]) }, { lon: Number(match[3]), lat: Number(match[4]) })
		response.setHeader('Content-Type', 'application/json')
		response.end(JSON.stringify({ code: 'Ok', routes: [route] }))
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

/** Routes the server through `stub` until the returned function restores the previous service. */
export async function routeThrough(stub: RoutingStub): Promise<() => Promise<void>> {
	const previousUrl = await configuredRoutingUrl()
	await occ('config:app:set', 'tripbook', 'osrm_url', '--value', stub.url)
	return async () => {
		if (previousUrl === undefined) {
			await occ('config:app:delete', 'tripbook', 'osrm_url')
		} else {
			await occ('config:app:set', 'tripbook', 'osrm_url', '--value', previousUrl)
		}
	}
}

/**
 * Lets the test decide drive times: the test user's home is `home` and the server routes
 * through the stub (see hourPerLatitudeDegree) until the returned function is called, which
 * restores both.
 */
export async function useStubbedRouting(api: APIRequestContext, home: Home): Promise<() => Promise<void>> {
	const stub = await startRoutingStub(hourPerLatitudeDegree)
	const restoreRouting = await routeThrough(stub)
	const previousHome = (await (await api.get('settings')).json()).ocs.data.home
	expect((await api.put('settings', { data: { home } })).ok()).toBe(true)

	return async () => {
		await api.put('settings', { data: { home: previousHome } })
		await restoreRouting()
		await stub.stop()
	}
}

async function queuedTravelJobs(): Promise<TravelJob[]> {
	return JSON.parse(await occ('background-job:list', `--class=${TRAVEL_JOB}`, `--limit=${MAX_LISTED_JOBS}`, '--output=json'))
}

async function execute(jobs: TravelJob[]): Promise<void> {
	for (const job of jobs) {
		await occ('background-job:execute', '--force-execute', job.id)
	}
}

/** Runs the queued drive time jobs of the given places, which the server leaves to the cron job. */
export async function computeDriveTimes(placeIds: string[]): Promise<void> {
	const wanted = (await queuedTravelJobs()).filter((job) => placeIds.includes(JSON.parse(job.argument).placeId))
	expect(wanted).toHaveLength(placeIds.length)
	await execute(wanted)
}

/** Runs every queued drive time job, also those that the jobs queue for the next batch of places. */
export async function computeAllDriveTimes(): Promise<void> {
	for (let jobs = await queuedTravelJobs(); jobs.length > 0; jobs = await queuedTravelJobs()) {
		await execute(jobs)
	}
}
