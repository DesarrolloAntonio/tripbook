/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'
import { ApiError } from '../../../src/api/http.ts'
import { fieldErrorMessages, fieldErrorsOf } from '../../../src/models/placeFieldErrors.ts'

describe('fieldErrorMessages', () => {
	it('explains each invalid field in the user language', () => {
		const messages = fieldErrorMessages({ name: 'required', link: 'must be an http(s) URL' })

		expect(messages).toEqual({
			name: 'Enter a name of up to 255 characters',
			link: 'Enter a web address starting with http:// or https://',
		})
	})

	it('reports invalid coordinates once, as a location error', () => {
		const messages = fieldErrorMessages({ latitude: 'both', longitude: 'both' })

		expect(messages).toEqual({ location: 'Choose the location again: the coordinates are not valid' })
	})

	it('ignores fields the form does not show', () => {
		expect(fieldErrorMessages({ coverPhotoId: 'must be null or a photo id' })).toEqual({})
	})

	it('has no field messages for a failure that is not about fields', () => {
		expect(fieldErrorsOf(new ApiError(500))).toEqual({})
		expect(fieldErrorsOf(new ApiError(400, 'Invalid', undefined, { tags: 'too many' }))).toEqual({ tags: 'Use up to 50 different tags of up to 64 characters' })
	})
})
