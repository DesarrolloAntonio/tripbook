<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Sync;

use OCA\Tripbook\Db\Category;
use OCA\Tripbook\Db\Collection;
use OCA\Tripbook\Db\Membership;
use OCA\Tripbook\Db\Photo;
use OCA\Tripbook\Db\Place;
use OCA\Tripbook\Db\SyncRepository;
use OCA\Tripbook\Sync\Validator\EntityValidator;

/**
 * What EntityWriter needs to know about one entity type.
 */
final readonly class EntityBinding {
	/**
	 * @param SyncRepository<Place>|SyncRepository<Collection>|SyncRepository<Membership>|SyncRepository<Photo>|SyncRepository<Category> $repository
	 * @param \Closure():(Place|Collection|Membership|Photo|Category) $factory new, empty entity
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
	 * @psalm-suppress PossiblyInvalidArgument a binding's factory builds its repository's entity class
	 */
	public function insert(Place|Collection|Membership|Photo|Category $row): void {
		$this->repository->insert($row);
	}

	/** @psalm-suppress PossiblyInvalidArgument rows come from this binding's repository or factory */
	public function update(Place|Collection|Membership|Photo|Category $row): void {
		$this->repository->update($row);
	}
}
