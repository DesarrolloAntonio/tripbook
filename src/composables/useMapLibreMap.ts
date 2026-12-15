/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type * as MapLibre from 'maplibre-gl'
import type { ControlPosition, Map as MapLibreMap, MapOptions } from 'maplibre-gl'
import type { Ref } from 'vue'

import { onScopeDispose, ref, shallowRef, watch } from 'vue'
import { t } from '../l10n.ts'
import { logger } from '../logger.ts'
import { ignoreMissingStyleImages, loadMapLibre } from '../utils/loadMapLibre.ts'

function mapLocale(): Record<string, string> {
	return {
		'CooperativeGesturesHandler.WindowsHelpText': t('tripbook', 'Use ctrl + scroll to zoom the map'),
		'CooperativeGesturesHandler.MacHelpText': t('tripbook', 'Use ⌘ + scroll to zoom the map'),
		'CooperativeGesturesHandler.MobileHelpText': t('tripbook', 'Use two fingers to move the map'),
		'AttributionControl.ToggleAttribution': t('tripbook', 'Toggle attribution'),
		'AttributionControl.MapFeedback': t('tripbook', 'Map feedback'),
		'NavigationControl.ZoomIn': t('tripbook', 'Zoom in'),
		'NavigationControl.ZoomOut': t('tripbook', 'Zoom out'),
		'NavigationControl.ResetBearing': t('tripbook', 'Reset bearing to north'),
		'Map.Title': t('tripbook', 'Map'),
		'Popup.Close': t('tripbook', 'Close'),
	}
}

export interface UseMapLibreMapOptions {
	container: Ref<HTMLElement | null>
	createOptions: (element: HTMLElement) => Omit<MapOptions, 'container'>
	navigation?: ControlPosition | false
	onCreated?: (maplibre: typeof MapLibre, map: MapLibreMap, element: HTMLElement) => void
	onLoad?: (maplibre: typeof MapLibre, map: MapLibreMap, element: HTMLElement) => void
	onCleanup?: () => void
	onError?: (error: unknown) => void
	onMapError?: (error: unknown) => void
}

/**
 * Manages lazy MapLibre initialization, missing-sprite suppression, optional navigation control,
 * container show/hide lifecycle, and safe unmount cleanup across all map components.
 */
export function useMapLibreMap(options: UseMapLibreMapOptions) {
	const map = shallowRef<MapLibreMap | undefined>(undefined)
	const unavailable = ref(false)
	let destroyed = false

	function destroyMap(): void {
		if (map.value === undefined) {
			return
		}
		options.onCleanup?.()
		map.value.remove()
		map.value = undefined
	}

	async function createMap(element: HTMLElement): Promise<void> {
		const maplibre = await loadMapLibre()
		if (destroyed || options.container.value !== element) {
			return
		}
		const instance = new maplibre.Map({
			container: element,
			locale: mapLocale(),
			...options.createOptions(element),
		})
		map.value = instance
		ignoreMissingStyleImages(instance)
		if (options.navigation !== undefined && options.navigation !== false) {
			instance.addControl(new maplibre.NavigationControl({ showCompass: false }), options.navigation)
		}
		instance.on('error', ({ error }) => {
			if (options.onMapError) {
				options.onMapError(error)
			} else {
				logger.error('Map error', { error })
			}
		})
		options.onCreated?.(maplibre, instance, element)
		instance.on('load', () => {
			if (destroyed || map.value !== instance) {
				return
			}
			options.onLoad?.(maplibre, instance, element)
		})
	}

	watch(options.container, async (element) => {
		if (element === null) {
			destroyMap()
			return
		}
		if (map.value !== undefined) {
			return
		}
		try {
			await createMap(element)
		} catch (error) {
			unavailable.value = true
			options.onError?.(error)
		}
	}, { immediate: true })

	onScopeDispose(() => {
		destroyed = true
		destroyMap()
	})

	function setCursor(cursor: string): void {
		if (map.value !== undefined) {
			map.value.getCanvas().style.cursor = cursor
		}
	}

	return {
		map,
		unavailable,
		setCursor,
	}
}
