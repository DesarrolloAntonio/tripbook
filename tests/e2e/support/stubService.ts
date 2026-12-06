/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { AddressInfo } from 'node:net'

import { createServer } from 'node:http'
import { occ } from './nextcloud.ts'

export interface StubService {
	url: string
	stop: () => Promise<void>
}

/** A local web service that answers every GET with the JSON that `answer` makes of its path and query. */
export async function startStubService(answer: (pathAndQuery: string) => unknown): Promise<StubService> {
	const server = createServer((request, response) => {
		response.setHeader('Content-Type', 'application/json')
		response.end(JSON.stringify(answer(request.url ?? '')))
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

async function appConfig(key: string): Promise<string | undefined> {
	try {
		return (await occ('config:app:get', 'tripbook', key)).trim()
	} catch {
		// `config:app:get` fails for a key that was never set.
		return undefined
	}
}

/** Sets a setting of the app until the returned function puts back what it was. */
export async function useAppConfig(key: string, value: string): Promise<() => Promise<void>> {
	const previous = await appConfig(key)
	await occ('config:app:set', 'tripbook', key, '--value', value)
	return async () => {
		if (previous === undefined) {
			await occ('config:app:delete', 'tripbook', key)
		} else {
			await occ('config:app:set', 'tripbook', key, '--value', previous)
		}
	}
}
