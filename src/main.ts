/*!
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { createPinia } from 'pinia'
import { createApp } from 'vue'
import App from './App.vue'
import { createAppRouter } from './router.ts'

import './styles/print.scss'
import './styles/theme.scss'
import './styles/dossierPrint.scss'

createApp(App)
	.use(createPinia())
	.use(createAppRouter())
	.mount('#content')
