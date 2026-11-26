/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'
import { initialMapPosition, parseMapPositionQuery, parseStoredPosition, toMapPositionQuery } from '../../../src/models/mapPosition.ts'

const STORED = JSON.stringify({ lat: 41, lon: -4, zoom: 7 })

describe('parseMapPositionQuery', () => {
	it('reads lat, lon and z', () => {
		expect(parseMapPositionQuery({ lat: '40.4', lon: '-3.7', z: '9.5' })).toEqual({ lat: 40.4, lon: -3.7, zoom: 9.5 })
	})

	it.each([
		['a missing key', { lat: '40', lon: '-3' }],
		['an empty value', { lat: '', lon: '-3', z: '5' }],
		['text', { lat: 'north', lon: '-3', z: '5' }],
		['a latitude beyond 90', { lat: '91', lon: '0', z: '5' }],
		['a longitude beyond 180', { lat: '0', lon: '181', z: '5' }],
		['a negative zoom', { lat: '0', lon: '0', z: '-1' }],
		['a repeated key', { lat: ['1', '2'], lon: '0', z: '5' }],
	])('is null for %s', (_name, query) => {
		expect(parseMapPositionQuery(query)).toBeNull()
	})
})

describe('toMapPositionQuery', () => {
	it('rounds to a stable, short URL', () => {
		expect(toMapPositionQuery({ lat: 40.416775123, lon: -3.703790987, zoom: 9.456 })).toEqual({ lat: '40.41678', lon: '-3.70379', z: '9.46' })
	})
})

describe('parseStoredPosition', () => {
	it('reads a saved position', () => {
		expect(parseStoredPosition(STORED)).toEqual({ lat: 41, lon: -4, zoom: 7 })
	})

	it.each([['nothing saved', null], ['corrupt JSON', '{lat:'], ['a non-object', '5'], ['null', 'null'], ['missing fields', '{"lat":1}']])('is null for %s', (_name, stored) => {
		expect(parseStoredPosition(stored)).toBeNull()
	})
})

describe('initialMapPosition', () => {
	it('prefers the URL over the saved position', () => {
		expect(initialMapPosition({ lat: '10', lon: '20', z: '3' }, STORED)).toEqual({ lat: 10, lon: 20, zoom: 3 })
	})

	it('falls back to the saved position, then to null (fit the places)', () => {
		expect(initialMapPosition({}, STORED)).toEqual({ lat: 41, lon: -4, zoom: 7 })
		expect(initialMapPosition({}, null)).toBeNull()
	})
})
