<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Sync;

use OCA\Tripbook\Db\Category;
use OCA\Tripbook\Db\ChecklistItem;
use OCA\Tripbook\Db\ChecklistTemplate;
use OCA\Tripbook\Db\Collection;
use OCA\Tripbook\Db\Membership;
use OCA\Tripbook\Db\Photo;
use OCA\Tripbook\Db\Place;
use OCA\Tripbook\Db\Stop;
use OCA\Tripbook\Db\SyncEntity;
use OCA\Tripbook\Db\SyncRepository;
use OCA\Tripbook\Db\Trip;
use OCA\Tripbook\Db\TripBooking;
use OCA\Tripbook\Db\TripExpense;
use OCA\Tripbook\Db\TripPhoto;
use OCA\Tripbook\Sync\Validator\EntityValidator;

/**
 * What EntityWriter needs to know about one entity type.
 */
final readonly class EntityBinding {
	/**
	 * @param SyncRepository<Place>|SyncRepository<Collection>|SyncRepository<Membership>|SyncRepository<Photo>|SyncRepository<Category>|SyncRepository<Trip>|SyncRepository<TripPhoto>|SyncRepository<Stop>|SyncRepository<ChecklistItem>|SyncRepository<ChecklistTemplate>|SyncRepository<TripBooking>|SyncRepository<TripExpense> $repository
	 * @param \Closure():SyncEntity $factory new, empty entity
	 * @param list<DeleteCascade> $deleteCascades
	 * @param list<WriteHook> $writeHooks run after a create or a change of a live row
	 */
	public function __construct(
		public SyncRepository $repository,
		public EntityValidator $validator,
		public \Closure $factory,
		public array $deleteCascades = [],
		public ?MutationGuard $guard = null,
		public array $writeHooks = [],
	) {
	}

	/**
	 * @throws \OCP\DB\Exception
	 * @psalm-suppress ArgumentTypeCoercion a binding's factory builds its repository's entity class
	 */
	public function insert(SyncEntity $row): void {
		$this->repository->insert($row);
	}

	/** @psalm-suppress ArgumentTypeCoercion rows come from this binding's repository or factory */
	public function update(SyncEntity $row): void {
		$this->repository->update($row);
	}
}
