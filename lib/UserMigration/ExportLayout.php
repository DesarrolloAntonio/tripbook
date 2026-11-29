<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\UserMigration;

use OCA\Tripbook\Sync\EntityType;

/**
 * Where Tripbook's data sits inside a user export, and the version of that format.
 *
 * Bump SCHEMA_VERSION whenever the files change in a way an older import cannot read.
 */
final class ExportLayout {
	public const int SCHEMA_VERSION = 1;

	public const string ROOT = 'tripbook/';
	public const string META = self::ROOT . 'meta.json';
	public const string SETTINGS = self::ROOT . 'settings.json';

	/** Key of the schema version in META. */
	public const string META_SCHEMA_VERSION = 'schemaVersion';

	/** Key of a photo record that holds the photo file's path inside the user's Files. */
	public const string PHOTO_PATH = 'path';

	/** Row columns that belong to the database, not to the data. */
	public const array BOOKKEEPING = ['version', 'deleted', 'createdAt', 'updatedAt'];

	/** Photo columns that point at a file of the source server. */
	public const array PHOTO_FILE_COLUMNS = ['fileId'];

	/** Where the files migrator keeps the user's Files in an export. */
	public const string FILES_MIGRATOR_ROOT = 'files/files/';

	public static function entities(EntityType $type): string {
		return self::ROOT . $type->value . 's.json';
	}
}
