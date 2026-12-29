<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Sync;

use OCA\Tripbook\Db\Category;
use OCA\Tripbook\Db\CategoryRepository;
use OCA\Tripbook\Db\ChecklistItem;
use OCA\Tripbook\Db\ChecklistItemRepository;
use OCA\Tripbook\Db\ChecklistTemplate;
use OCA\Tripbook\Db\ChecklistTemplateRepository;
use OCA\Tripbook\Db\Collection;
use OCA\Tripbook\Db\CollectionRepository;
use OCA\Tripbook\Db\Membership;
use OCA\Tripbook\Db\MembershipRepository;
use OCA\Tripbook\Db\Photo;
use OCA\Tripbook\Db\PhotoRepository;
use OCA\Tripbook\Db\Place;
use OCA\Tripbook\Db\PlaceRepository;
use OCA\Tripbook\Db\Stop;
use OCA\Tripbook\Db\StopRepository;
use OCA\Tripbook\Db\SyncEntity;
use OCA\Tripbook\Db\Trip;
use OCA\Tripbook\Db\TripBooking;
use OCA\Tripbook\Db\TripBookingRepository;
use OCA\Tripbook\Db\TripExpense;
use OCA\Tripbook\Db\TripExpenseRepository;
use OCA\Tripbook\Db\TripPhoto;
use OCA\Tripbook\Db\TripPhotoRepository;
use OCA\Tripbook\Db\TripRepository;
use OCA\Tripbook\Exception\ValidationFailed;
use OCA\Tripbook\Sync\Validator\BookingValidator;
use OCA\Tripbook\Sync\Validator\CategoryValidator;
use OCA\Tripbook\Sync\Validator\ChecklistItemValidator;
use OCA\Tripbook\Sync\Validator\ChecklistTemplateValidator;
use OCA\Tripbook\Sync\Validator\CollectionValidator;
use OCA\Tripbook\Sync\Validator\ExpenseValidator;
use OCA\Tripbook\Sync\Validator\MembershipValidator;
use OCA\Tripbook\Sync\Validator\PhotoValidator;
use OCA\Tripbook\Sync\Validator\PlaceValidator;
use OCA\Tripbook\Sync\Validator\StopValidator;
use OCA\Tripbook\Sync\Validator\TripPhotoValidator;
use OCA\Tripbook\Sync\Validator\TripValidator;
use OCP\DB\Exception as DbException;
use OCP\IDBConnection;

/**
 * The single write path for syncable entities (sync push, REST, jobs).
 *
 * Each apply() runs in its own transaction and allocates at most one version, which is
 * stamped on every row the mutation touches. The version is allocated first: its row
 * lock serializes writers of the same user, so the row is read after any concurrent
 * write committed. When nothing is written (rejections, no-ops, aborted conflicts) the
 * transaction is rolled back, which also gives the version back.
 *
 * Entity-specific behaviour lives in the EntityBinding of each type (repository,
 * validator, factory, delete cascades, guard, write hooks); this class only knows the
 * generic sync columns.
 *
 * Side effects outside the database (files, background jobs) are never done inside the transaction:
 * cascades defer them to AfterCommit, which this class runs after committing when its
 * transaction is the outermost one, and discards when it rolls back. A caller that wraps
 * apply() in its own transaction must do the same after its commit/rollback.
 */
final class EntityWriter {
	/** @var array<string, EntityBinding> EntityType value => binding */
	private readonly array $bindings;

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly IDBConnection $connection,
		private readonly VersionClock $clock,
		private readonly RowStamper $stamper,
		private readonly AfterCommit $afterCommit,
		private readonly StorableText $storable,
		PlaceRepository $places,
		PlaceValidator $placeValidator,
		PlaceGuard $placeGuard,
		CollectionRepository $collections,
		CollectionValidator $collectionValidator,
		MembershipRepository $memberships,
		MembershipValidator $membershipValidator,
		MembershipGuard $membershipGuard,
		MembershipDeleteCascade $membershipCascade,
		PhotoRepository $photos,
		PhotoValidator $photoValidator,
		PhotoGuard $photoGuard,
		PhotoCascade $photoCascade,
		TravelHook $travelHook,
		ReferenceCacheHook $referenceCacheHook,
		CategoryRepository $categories,
		CategoryValidator $categoryValidator,
		CategoryDeleteCascade $categoryCascade,
		TripRepository $trips,
		TripValidator $tripValidator,
		TripGuard $tripGuard,
		TripPhotoRepository $tripPhotos,
		TripPhotoValidator $tripPhotoValidator,
		TripPhotoCascade $tripPhotoCascade,
		TripPhotoGuard $tripPhotoGuard,
		StopRepository $stops,
		StopValidator $stopValidator,
		StopGuard $stopGuard,
		StopCascade $stopCascade,
		TripShareCascade $tripShareCascade,
		TripRouteCascade $tripRouteCascade,
		TripChecklistCascade $tripChecklistCascade,
		TripBookingCascade $tripBookingCascade,
		ChecklistItemRepository $checklistItems,
		ChecklistItemValidator $checklistItemValidator,
		ChecklistItemGuard $checklistItemGuard,
		ChecklistTemplateRepository $checklistTemplates,
		ChecklistTemplateValidator $checklistTemplateValidator,
		ChecklistTemplateGuard $checklistTemplateGuard,
		TripBookingRepository $bookings,
		BookingValidator $bookingValidator,
		BookingGuard $bookingGuard,
		TripExpenseRepository $expenses,
		ExpenseValidator $expenseValidator,
		ExpenseGuard $expenseGuard,
		TripExpenseCascade $tripExpenseCascade,
	) {
		$this->bindings = [
			EntityType::Place->value => new EntityBinding($places, $placeValidator, static fn (): Place => new Place(), [$membershipCascade, $photoCascade, $stopCascade, $travelHook, $referenceCacheHook], $placeGuard, [$travelHook, $referenceCacheHook]),
			EntityType::Collection->value => new EntityBinding($collections, $collectionValidator, static fn (): Collection => new Collection(), [$membershipCascade]),
			EntityType::Membership->value => new EntityBinding($memberships, $membershipValidator, static fn (): Membership => new Membership(), [], $membershipGuard),
			EntityType::Photo->value => new EntityBinding($photos, $photoValidator, static fn (): Photo => new Photo(), [$photoCascade, $referenceCacheHook], $photoGuard, [$photoCascade, $referenceCacheHook]),
			EntityType::Category->value => new EntityBinding($categories, $categoryValidator, static fn (): Category => new Category(), [$categoryCascade], null, [$referenceCacheHook]),
			EntityType::Trip->value => new EntityBinding($trips, $tripValidator, static fn (): Trip => new Trip(), [$tripPhotoCascade, $stopCascade, $tripShareCascade, $tripRouteCascade, $tripChecklistCascade, $tripBookingCascade, $tripExpenseCascade], $tripGuard),
			EntityType::TripPhoto->value => new EntityBinding($tripPhotos, $tripPhotoValidator, static fn (): TripPhoto => new TripPhoto(), [$tripPhotoCascade], $tripPhotoGuard, [$tripPhotoCascade]),
			EntityType::Stop->value => new EntityBinding($stops, $stopValidator, static fn (): Stop => new Stop(), [$stopCascade], $stopGuard, [$stopCascade]),
			EntityType::ChecklistItem->value => new EntityBinding($checklistItems, $checklistItemValidator, static fn (): ChecklistItem => new ChecklistItem(), [], $checklistItemGuard),
			EntityType::ChecklistTemplate->value => new EntityBinding($checklistTemplates, $checklistTemplateValidator, static fn (): ChecklistTemplate => new ChecklistTemplate(), [], $checklistTemplateGuard),
			EntityType::Booking->value => new EntityBinding($bookings, $bookingValidator, static fn (): TripBooking => new TripBooking(), [$tripExpenseCascade], $bookingGuard),
			EntityType::Expense->value => new EntityBinding($expenses, $expenseValidator, static fn (): TripExpense => new TripExpense(), [], $expenseGuard),
		];
	}

	/**
	 * @param bool $abortOnConflict apply nothing if any field conflicts (REST If-Match semantics)
	 * @throws \Throwable only for unexpected (DB) errors; every expected outcome is an ApplyResult
	 */
	public function apply(string $userId, Mutation $mutation, bool $abortOnConflict = false): ApplyResult {
		$binding = $this->bindings[$mutation->type] ?? null;
		if ($binding === null) {
			return ApplyResult::invalid(['type' => 'unknown entity type']);
		}
		if ($mutation->op !== Mutation::UPSERT && $mutation->op !== Mutation::DELETE) {
			return ApplyResult::invalid(['op' => 'must be upsert or delete']);
		}
		if (!Uuid::isV7($mutation->id)) {
			return ApplyResult::rejected(ApplyResult::REASON_INVALID_ID);
		}

		$guardContext = null;
		if ($mutation->op === Mutation::UPSERT && $binding->guard instanceof ExternalPrefetchGuard) {
			$guardContext = $binding->guard->prefetch($userId, $mutation->id, $mutation->fields);
		}

		// Nested calls (e.g. inside a caller's transaction) use a savepoint.
		$mark = $this->afterCommit->mark();
		$this->connection->beginTransaction();
		try {
			$version = $this->clock->next($userId);
			[$result, $wrote] = $mutation->op === Mutation::DELETE
				? $this->delete($binding, $userId, $mutation, $version)
				: $this->upsert($binding, $userId, $mutation, $version, $abortOnConflict, $guardContext);
		} catch (\Throwable $e) {
			$this->connection->rollBack();
			$this->afterCommit->discardSince($mark);
			throw $e;
		}
		if (!$wrote) {
			$this->connection->rollBack();
			$this->afterCommit->discardSince($mark);
			return $result;
		}
		try {
			$this->connection->commit();
		} catch (\Throwable $e) {
			// Nothing was committed: the queued file work (e.g. trashing photo files) must not run.
			try {
				if ($this->connection->inTransaction()) {
					$this->connection->rollBack();
				}
			} catch (\Throwable) {
				// The commit error is the one to report.
			}
			$this->afterCommit->discardSince($mark);
			throw $e;
		}
		if (!$this->connection->inTransaction()) {
			$this->afterCommit->run();
		}
		return $result;
	}

	/**
	 * @param ?array<string, mixed> $guardContext
	 * @return array{ApplyResult, bool} result and whether something was written
	 */
	private function upsert(EntityBinding $binding, string $userId, Mutation $mutation, int $version, bool $abortOnConflict, ?array $guardContext): array {
		$current = $binding->repository->findOwned($userId, $mutation->id);
		if ($current === null) {
			// A base version means the client saw a server row with this id. It is gone, so it
			// was deleted and its tombstone purged: never resurrect it. Creates send null.
			if ($mutation->baseVersion !== null) {
				return [ApplyResult::rejected(ApplyResult::REASON_DELETED), false];
			}
			return $this->create($binding, $userId, $mutation, $version, $guardContext);
		}
		if ($current->deleted) {
			return [ApplyResult::rejected(ApplyResult::REASON_DELETED, Serializer::toArray($current)), false];
		}

		try {
			$fields = $this->validated($binding, $mutation->fields, $current);
		} catch (ValidationFailed $e) {
			return [ApplyResult::invalid($e->errors), false];
		}
		$rejection = $this->runGuard($binding->guard, $userId, $current->id, $fields, $current, $guardContext);
		if ($rejection !== null) {
			return [$rejection, false];
		}

		$conflicts = $this->conflictFields($binding, $current, $fields, $mutation->baseVersion);
		if ($conflicts !== [] && $abortOnConflict) {
			return [ApplyResult::conflict($current->version, $conflicts, Serializer::toArray($current)), false];
		}

		$changed = [];
		/** @psalm-suppress MixedAssignment */
		foreach ($fields as $field => $value) {
			if (!in_array($field, $conflicts, true) && !self::valuesEqual($this->read($current, $field), $value)) {
				$this->write($current, $field, $value);
				$changed[] = $field;
			}
		}

		if ($changed === []) {
			$server = Serializer::toArray($current);
			return [$conflicts === []
				? ApplyResult::applied($current->version, $server)
				: ApplyResult::conflict($current->version, $conflicts, $server), false];
		}

		$this->stamper->stamp($current, $version, $changed);
		$binding->update($current);
		foreach ($binding->writeHooks as $hook) {
			$hook->afterWrite($userId, $current, $version, $changed);
		}
		$server = Serializer::toArray($current);
		return [$conflicts === []
			? ApplyResult::applied($version, $server)
			: ApplyResult::conflict($version, $conflicts, $server), true];
	}

	/**
	 * @param array<array-key, mixed> $fields
	 * @return array<string, mixed> the fields as the validator of the type normalizes them
	 * @throws ValidationFailed
	 */
	private function validated(EntityBinding $binding, array $fields, ?SyncEntity $current): array {
		// PHP makes an integer key of a name like "7", which no validator takes; and the
		// number is not to be trusted, as merging arrays on the way here renumbers such keys.
		if (array_filter(array_keys($fields), is_int(...)) !== []) {
			throw new ValidationFailed(['fields' => 'field names must not be numbers']);
		}
		/** @var array<string, mixed> $fields */
		$valid = $binding->validator->validate($fields, $current);
		$this->storable->check($valid);
		return $valid;
	}

	/**
	 * @param ?array<string, mixed> $guardContext
	 * @return array{ApplyResult, bool}
	 */
	private function create(EntityBinding $binding, string $userId, Mutation $mutation, int $version, ?array $guardContext): array {
		if ($binding->repository->idExists($mutation->id)) {
			return [ApplyResult::rejected(ApplyResult::REASON_NOT_FOUND), false];
		}
		try {
			$fields = $this->validated($binding, $mutation->fields, null);
		} catch (ValidationFailed $e) {
			return [ApplyResult::invalid($e->errors), false];
		}
		$rejection = $this->runGuard($binding->guard, $userId, $mutation->id, $fields, null, $guardContext);
		if ($rejection !== null) {
			return [$rejection, false];
		}

		$entity = ($binding->factory)();
		$entity->id = $mutation->id;
		$entity->userId = $userId;
		$entity->deleted = false;
		/** @psalm-suppress MixedAssignment */
		foreach ([...$binding->validator->defaults(), ...$fields] as $field => $value) {
			$this->write($entity, $field, $value);
		}
		$this->stamper->stamp($entity, $version, array_keys($fields));

		try {
			$binding->insert($entity);
		} catch (DbException $e) {
			// Same id inserted concurrently by another user (same-user writes are serialized).
			if ($e->getReason() === DbException::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
				return [ApplyResult::rejected(ApplyResult::REASON_NOT_FOUND), false];
			}
			throw $e;
		}
		foreach ($binding->writeHooks as $hook) {
			$hook->afterWrite($userId, $entity, $version, array_keys($fields));
		}
		return [ApplyResult::applied($version, Serializer::toArray($entity)), true];
	}

	/** @return array{ApplyResult, bool} */
	private function delete(EntityBinding $binding, string $userId, Mutation $mutation, int $version): array {
		$current = $binding->repository->findOwned($userId, $mutation->id);
		if ($current === null) {
			return [ApplyResult::rejected(ApplyResult::REASON_NOT_FOUND), false];
		}
		if ($current->deleted) {
			return [ApplyResult::applied($current->version, Serializer::toArray($current)), false];
		}

		$current->deleted = true;
		$this->stamper->stamp($current, $version);
		$binding->update($current);
		foreach ($binding->deleteCascades as $cascade) {
			$cascade->afterDelete($userId, $current, $version);
		}
		return [ApplyResult::applied($version, Serializer::toArray($current)), true];
	}

	/**
	 * Submitted fields whose value differs from the server value and that the server changed
	 * after $baseVersion (any differing field when there is no base version), widened to whole
	 * coupled groups. Submitted order.
	 *
	 * @param array<string, mixed> $fields normalized
	 * @return list<string>
	 */
	private function conflictFields(EntityBinding $binding, SyncEntity $current, array $fields, ?int $baseVersion): array {
		$conflicting = [];
		/** @psalm-suppress MixedAssignment */
		foreach ($fields as $field => $value) {
			// Equal values never conflict: both sides already converged.
			$isConflict = !self::valuesEqual($this->read($current, $field), $value)
				&& ($baseVersion === null || ($current->fieldVersions[$field] ?? 0) > $baseVersion);
			if ($isConflict) {
				$conflicting[$field] = true;
			}
		}
		foreach ($binding->validator->coupledFields() as $group) {
			if (array_intersect_key($conflicting, array_flip($group)) !== []) {
				foreach ($group as $field) {
					$conflicting[$field] = true;
				}
			}
		}
		return array_values(array_filter(array_keys($fields), static fn (string $f): bool => isset($conflicting[$f])));
	}

	/**
	 * @param array<string, mixed> $fields
	 * @param ?array<string, mixed> $guardContext
	 */
	private function runGuard(?MutationGuard $guard, string $userId, string $id, array $fields, ?SyncEntity $current, ?array $guardContext): ?ApplyResult {
		if ($guard === null) {
			return null;
		}
		if ($guard instanceof ExternalPrefetchGuard && $guardContext !== null) {
			return $guard->checkWithContext($userId, $id, $fields, $current, $guardContext);
		}
		return $guard->check($userId, $id, $fields, $current);
	}

	/**
	 * Compares normalized field values ignoring object key order (MySQL 8 reorders JSON object
	 * keys, and clients may send maps such as dayNotes in any order) while preserving list order.
	 */
	private static function valuesEqual(mixed $a, mixed $b): bool {
		if (!is_array($a) || !is_array($b)) {
			return $a === $b;
		}
		if (count($a) !== count($b)) {
			return false;
		}
		if ($a === []) {
			return true;
		}
		$aIsList = array_is_list($a);
		$bIsList = array_is_list($b);
		if ($aIsList !== $bIsList) {
			return false;
		}
		if ($aIsList) {
			/** @psalm-suppress MixedAssignment */
			foreach ($a as $index => $item) {
				if (!self::valuesEqual($item, $b[$index])) {
					return false;
				}
			}
			return true;
		}
		/** @psalm-suppress MixedAssignment */
		foreach ($a as $key => $item) {
			if (!array_key_exists($key, $b) || !self::valuesEqual($item, $b[$key])) {
				return false;
			}
		}
		return true;
	}

	private function read(object $entity, string $field): mixed {
		return (new \ReflectionProperty($entity, $field))->getValue($entity);
	}

	private function write(object $entity, string $field, mixed $value): void {
		(new \ReflectionProperty($entity, $field))->setValue($entity, $value);
	}
}
