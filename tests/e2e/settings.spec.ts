/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { expect, test } from '@playwright/test'
import { login, openApp } from './support/nextcloud.ts'
import { stubMapStyle } from './support/places.ts'

test('the settings dialog blocks an invalid photo folder and links the project', async ({ page }) => {
	await stubMapStyle(page)
	await login(page)
	await openApp(page)

	await page.getByRole('navigation', { name: 'Places' }).getByText('Settings', { exact: true }).click()
	const dialog = page.getByRole('dialog', { name: 'Tripbook settings' })
	await expect(dialog.getByText('Drive times update in the background after changing home.')).toBeVisible()

	await dialog.getByRole('textbox', { name: 'Folder' }).fill('../x')
	await expect(dialog.getByText('Enter a folder path such as Tripbook/Photos')).toBeVisible()
	await expect(dialog.getByRole('button', { name: 'Save folder' })).toBeDisabled()

	await expect(dialog.getByRole('link', { name: 'Source code' })).toHaveAttribute('href', /^https:\/\//)
	// No donation page yet (Application::DONATION_URL is null): no Donate button.
	await expect(dialog.getByRole('link', { name: 'Donate' })).toHaveCount(0)
})
