/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { BuiltInCategory, CategoryFields, CategoryKey } from '../api/types.ts'

import { BUILT_IN_CATEGORIES } from '../api/types.ts'
import { CATEGORY_ICON_PATHS, customIconImage, customIconPath, isEmojiIcon } from '../utils/categoryIcons.ts'
import { categoryCssColor } from '../utils/mapColors.ts'
import { categoryName, categoryPlural } from './place.ts'

/** How a category is named and drawn, whether built-in or the user's own. */
export interface CategoryLook {
	/** "Hotel": the category of one place. */
	label: string
	/** "Hotels": the navigation and the filters (a custom category keeps its name). */
	plural: string
	/** MDI SVG path; unused when the category has an emoji. */
	iconPath: string
	/** The emoji the category is drawn with instead of an icon, or null. */
	emoji: string | null
	/** The image of the map markers (addCategoryIcons). */
	markerImage: string
	/** A key of CATEGORY_COLORS; null for a built-in category, which the map colors by status. */
	color: string | null
	builtIn: boolean
}

/** The limit of CategoryValidator. */
export const MAX_CATEGORY_NAME_LENGTH = 64

/** The category given to places that have none of their own. */
export const DEFAULT_CATEGORY: BuiltInCategory = 'general'

/** The id of a category of the user's own: a lowercase UUID v7, like every synced id. */
const CATEGORY_ID = /^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/

export function isBuiltInCategory(key: CategoryKey): key is BuiltInCategory {
	return (BUILT_IN_CATEGORIES as readonly string[]).includes(key)
}

/** Whether `value` can be the category of a place: a built-in one or the id of one of the user's. */
export function isCategoryKey(value: string): boolean {
	return isBuiltInCategory(value) || CATEGORY_ID.test(value)
}

function builtInLook(category: BuiltInCategory): CategoryLook {
	return {
		label: categoryName(category),
		plural: categoryPlural(category),
		iconPath: CATEGORY_ICON_PATHS[category],
		emoji: null,
		markerImage: category,
		color: null,
		builtIn: true,
	}
}

function customLook({ name, icon, color }: CategoryFields): CategoryLook {
	return {
		label: name,
		plural: name,
		iconPath: customIconPath(icon),
		emoji: isEmojiIcon(icon) ? icon : null,
		markerImage: customIconImage(icon),
		color,
		builtIn: false,
	}
}

/**
 * The look of the category `key`, given the user's category of that id when it is one. A key
 * that is neither (a category deleted meanwhile, whose places the server moved) looks general.
 */
export function categoryLook(key: CategoryKey, custom?: CategoryFields): CategoryLook {
	if (custom !== undefined) {
		return customLook(custom)
	}
	return builtInLook(isBuiltInCategory(key) ? key : DEFAULT_CATEGORY)
}

/** The color of a look for the page's CSS; undefined for a built-in category (the current color). */
export function lookCssColor(look: CategoryLook): string | undefined {
	return look.color === null ? undefined : categoryCssColor(look.color)
}
