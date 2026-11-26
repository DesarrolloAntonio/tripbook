<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Db;

use OCP\AppFramework\ORM\Attribute\Column;
use OCP\AppFramework\ORM\Repository;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\DB\Schema\ColumnType;

/**
 * Repository for entities whose single-column primary key is assigned by the caller.
 *
 * The NC35 ORM treats a single #[Id] without generator as an autoincrement column and leaves
 * it out of the INSERT, which cannot work for client-provided string ids. This insert()
 * writes every #[Column] property, the id included.
 *
 * @template T of object
 * @template-extends Repository<T>
 */
abstract class AssignedIdRepository extends Repository {
	/**
	 * @psalm-param T $entity
	 * @return T
	 * @throws \OCP\DB\Exception on constraint violations (e.g. duplicate id)
	 */
	#[\Override]
	public function insert(object $entity): object {
		$qb = $this->connection->getQueryBuilder();
		$values = [];
		foreach ((new \ReflectionObject($entity))->getProperties() as $property) {
			$attributes = $property->getAttributes(Column::class);
			if ($attributes === []) {
				continue;
			}

			$column = $attributes[0]->newInstance();
			/** @psalm-suppress MixedAssignment */
			$value = $property->getValue($entity);
			$values[$column->name] = $qb->createNamedParameter($value, $this->parameterType($column->type));
		}

		$qb->insert($this->getTableName())->values($values)->executeStatement();
		return $entity;
	}

	/**
	 * @return IQueryBuilder::PARAM_*
	 */
	private function parameterType(ColumnType $type): string|int {
		/** @psalm-suppress DeprecatedConstant, MixedReturnStatement PARAM_JSON is only discouraged in WHERE clauses */
		return match ($type) {
			ColumnType::Integer, ColumnType::Smallint, ColumnType::Bigint => IQueryBuilder::PARAM_INT,
			ColumnType::Boolean => IQueryBuilder::PARAM_BOOL,
			ColumnType::DatetimeImmutable => IQueryBuilder::PARAM_DATETIME_IMMUTABLE,
			ColumnType::Json => IQueryBuilder::PARAM_JSON,
			default => IQueryBuilder::PARAM_STR,
		};
	}
}
