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
	/** The migrator's version: the user migration app refuses an export of a newer one. */
	public const int SCHEMA_VERSION = 4;

	/** Exports of version 1 have no categories file: custom categories came with version 2. */
	public const int FIRST_VERSION_WITH_CATEGORIES = 2;

	/** Exports before version 3 have no files of trips, of their stops or of their photos. */
	public const int FIRST_VERSION_WITH_TRIPS = 3;

	/** Exports before version 4 have no checklist templates, checklist items, bookings or expenses. */
	public const int FIRST_VERSION_WITH_TRIP_DETAILS = 4;

	/** The entities exported, each in a file of its own, in the order they are imported (referenced ones first). */
	public const array TYPES = [...self::WRITTEN_TYPES, EntityType::TripPhoto];

	/** Syncable entity types intentionally excluded from user exports (none currently). */
	public const array EXCLUDED_TYPES = [];

	/**
	 * The entities the import writes with the data; trip photos come later, once their files
	 * are in Files (TripPhotoFileLinker), and booking/expense attachments are linked in the
	 * background too (AttachmentFileLinker).
	 *
	 * Booking must come before Expense because an expense can reference a bookingId.
	 */
	public const array WRITTEN_TYPES = [
		EntityType::Category,
		EntityType::Collection,
		EntityType::Place,
		EntityType::Membership,
		EntityType::Photo,
		EntityType::Trip,
		EntityType::Stop,
		EntityType::ChecklistTemplate,
		EntityType::ChecklistItem,
		EntityType::Booking,
		EntityType::Expense,
	];

	public const string ROOT = 'tripbook/';
	public const string SETTINGS = self::ROOT . 'settings.json';

	/** Key of a photo record that holds the photo file's path inside the user's Files. */
	public const string PHOTO_PATH = 'path';

	/** Key of a booking or expense record that holds its attachment paths inside the user's Files. */
	public const string ATTACHMENT_PATHS = 'filePaths';

	/** Row columns that belong to the database, not to the data. */
	public const array BOOKKEEPING = ['version', 'deleted', 'createdAt', 'updatedAt'];

	/** Photo columns that describe the file of the source server (the importing server reads them from the file it links). */
	public const array PHOTO_FILE_COLUMNS = ['fileId', 'mime'];

	/**
	 * Trip columns not exported: where its photos came from names a folder by its id on the
	 * source server.
	 */
	public const array TRIP_LOCAL_COLUMNS = ['source'];

	/** Trip photo columns that describe the file of the source server (the record names its path instead). */
	public const array TRIP_PHOTO_FILE_COLUMNS = ['fileId'];

	/** Booking and expense columns that describe file ids of the source server (the record names paths instead). */
	public const array ATTACHMENT_FILE_COLUMNS = ['fileIds'];

	/** Field of a place or a trip that points at one of its photos. */
	public const string COVER_PHOTO_ID = 'coverPhotoId';

	/** The settings that are exported and imported. */
	public const array SETTINGS_KEYS = ['home', 'photoFolder', 'matchRadiusM'];

	public static function entities(EntityType $type): string {
		return self::ROOT . $type->value . 's.json';
	}
}
