<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Db;

use OCP\AppFramework\ORM\Attribute\Column;
use OCP\AppFramework\ORM\Attribute\Entity;
use OCP\AppFramework\ORM\Attribute\Id;
use OCP\DB\Schema\ColumnType;

/**
 * A "fill in from the web" request of a user and, once its job finished, the draft.
 *
 * @psalm-suppress MissingConstructor, PossiblyUnusedProperty hydrated by the ORM
 */
#[Entity(name: AutofillRequestRepository::TABLE)]
final class AutofillRequest {
	public const string RUNNING = 'running';
	public const string DONE = 'done';
	public const string FAILED = 'failed';

	/** A finished draft is reused for the same search this long, then purged. */
	public const int LIFETIME_SECONDS = 86400;

	/** A request still running after this long lost its job or its AI task: it is finished as it is. */
	public const int RUNNING_TIMEOUT_SECONDS = 1800;

	#[Id]
	#[Column(name: 'id', type: ColumnType::String, length: 36)]
	public string $id;

	#[Column(name: 'user_id', type: ColumnType::String, length: 64)]
	public string $userId;

	/** Normalized search text (lower case, single spaces). */
	#[Column(name: 'query', type: ColumnType::String, length: 255)]
	public string $query;

	/** Language code of the texts. */
	#[Column(name: 'lang', type: ColumnType::String, length: 16)]
	public string $lang;

	/** running | done | failed */
	#[Column(name: 'status', type: ColumnType::String, length: 16)]
	public string $status = self::RUNNING;

	/** @var array<array-key, mixed>|null TripbookAutofillDraft once done */
	#[Column(name: 'draft', type: ColumnType::Json, nullable: true)]
	public ?array $draft = null;

	/** @var array<array-key, mixed>|null list<TripbookAutofillSource> once done */
	#[Column(name: 'sources', type: ColumnType::Json, nullable: true)]
	public ?array $sources = null;

	#[Column(name: 'created_at', type: ColumnType::DatetimeImmutable)]
	public \DateTimeImmutable $createdAt;
}
