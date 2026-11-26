/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { createPinia } from 'pinia'
import { createApp } from 'vue'
import App from './App.vue'
import { createAppRouter } from './router.ts'
import { useUiStore } from './stores/ui.ts'

const pinia = createPinia()
const router = createAppRouter()
const ui = useUiStore(pinia)
router.afterEach((route) => ui.followRoute(route))

createApp(App)
	.use(pinia)
	.use(router)
	.mount('#content')
