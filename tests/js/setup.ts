/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { vi } from 'vitest'

// Nextcloud provides these globals on its pages; @nextcloud/* libraries read them.
vi.stubGlobal('OC', { config: { modRewriteWorking: false }, coreApps: [], appswebroots: {} })
vi.stubGlobal('_oc_webroot', '')

// jsdom lacks ResizeObserver, which the @nextcloud/vue popovers observe with.
vi.stubGlobal('ResizeObserver', class {
	observe(): void {}
	unobserve(): void {}
	disconnect(): void {}
})

// jsdom lacks IntersectionObserver, which the infinite scroll uses.
vi.stubGlobal('IntersectionObserver', class {
	observe(): void {}
	unobserve(): void {}
	disconnect(): void {}
})
